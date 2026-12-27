<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Photo\Pipes\Init;

use App\Constants\PhotoAlbum as PA;
use App\DTO\PhotoCreate\InitDTO;
use App\Enum\MediaKind;
use App\Enum\UserUploadTrustLevel;
use App\Exceptions\UnauthorizedException;
use App\Exceptions\VersionMediaKindException;
use App\Models\Album;
use App\Models\Photo;
use App\Models\User;
use App\Repositories\ConfigManager;
use App\Services\Image\FileExtensionService;
use App\Services\Telemetry\TraceService;
use LycheeVerify\Contract\VerifyInterface;

/**
 * Feature 134 (FR-134-01 … 04, TE-134-01): finds the photo an upload becomes
 * a new version of.
 *
 * Runs after duplicate and live-partner detection: a byte-identical file or
 * a live partner never becomes a version. On SE with
 * `photo_versioning_enabled`, when the target is a regular album, the
 * candidates are its direct photos whose title equals the upload's file name,
 * both without a trailing media file extension, compared exactly, and whose
 * media kind is the upload's. Extensions are dropped on both sides because
 * a web upload keeps it in the title (`IMG_1.jpeg`) and an import does not
 * (`IMG_1`): `DSC1.NEF` and its export `DSC1.jpg` match either way (Q-134-02).
 * Exactly one candidate, owned by the uploader (or the uploader is an
 * admin), with a trusted upload not made by a guest, becomes the target; anything else leaves
 * it null and the upload makes a new photo as before.
 *
 * A file uploaded for a given photo (FR-134-20) skips the matching: that
 * photo is the target, or the upload fails.
 */
class FindVersionTarget extends AbstractInitPipe
{
	/** Titles are cut to this length when taken from the file name ({@see LoadFileMetadata}). */
	private const int NAME_LENGTH = 100;

	public function __construct(
		private readonly ConfigManager $config_manager,
		private readonly VerifyInterface $verify,
		private readonly FileExtensionService $file_extension_service,
		private readonly TraceService $trace,
	) {
	}

	protected function execute(InitDTO $state, \Closure $next): InitDTO
	{
		if ($state->version_of !== null) {
			$state->version_target = $this->givenTarget($state);

			return $next($state);
		}

		if (!$this->isEnabled() || !$state->album instanceof Album || $state->live_partner !== null || $state->exif_info === null) {
			return $next($state);
		}

		$name = $this->uploadName($state);
		$kind = $this->kindOf($state->exif_info->mime_type);
		$candidates = Photo::query()
			->join(PA::PHOTO_ALBUM, PA::PHOTO_ID, '=', 'photos.id')
			->where(PA::ALBUM_ID, '=', $state->album->id)
			->whereIn('photos.title', $this->titlesFor($name))
			->select('photos.*')
			->get()
			// Exact comparison in PHP: MySQL compares titles case-insensitively.
			->filter(fn (Photo $photo): bool => $this->stem($photo->title ?? '') === $name && $this->kindOf($photo->mime_type) === $kind)
			->values();

		$this->trace->addAttributeToCurrentSpan('lychee.album_id', $state->album->id);
		$this->trace->addAttributeToCurrentSpan('lychee.candidates', $candidates->count());

		$candidate = $candidates->count() === 1 ? $candidates->first() : null;
		$state->version_target = $candidate !== null && $this->mayVersion($state, $candidate) ? $candidate : null;

		return $next($state);
	}

	/**
	 * FR-134-20: the photo a file was uploaded for, read again in the job.
	 * The rights are checked again (they may have changed since the upload
	 * was received), and the file must be of the photo's media kind.
	 *
	 * @throws UnauthorizedException
	 * @throws VersionMediaKindException
	 */
	private function givenTarget(InitDTO $state): Photo
	{
		$photo = Photo::query()->findOrFail($state->version_of);
		if (!$this->isEnabled() || !$this->mayVersion($state, $photo)) {
			throw new UnauthorizedException();
		}
		if ($this->kindOf($state->exif_info?->mime_type) !== $this->kindOf($photo->mime_type)) {
			throw new VersionMediaKindException();
		}

		return $photo;
	}

	private function kindOf(?string $mime_type): MediaKind
	{
		return MediaKind::of($mime_type, $this->file_extension_service);
	}

	protected function getSpanName(): string
	{
		return 'photo.find_version_target';
	}

	private function isEnabled(): bool
	{
		return $this->verify->is_supporter() && $this->config_manager->getValueAsBool('photo_versioning_enabled');
	}

	/**
	 * The original file name (of the RAW file when the upload is one), cut
	 * like a title, without its media extension.
	 */
	private function uploadName(InitDTO $state): string
	{
		$file = $state->raw_source_file ?? $state->source_file;

		return $this->stem(mb_substr($file->getOriginalBasename(), 0, self::NAME_LENGTH, 'UTF-8'));
	}

	/**
	 * `$name` without a trailing media file extension; any other suffix
	 * (`Holiday.2024`) stays.
	 */
	private function stem(string $name): string
	{
		$extension = pathinfo($name, PATHINFO_EXTENSION);
		if ($extension === '' || !in_array('.' . strtolower($extension), $this->mediaExtensions(), true)) {
			return $name;
		}

		return mb_substr($name, 0, mb_strlen($name, 'UTF-8') - mb_strlen($extension, 'UTF-8') - 1, 'UTF-8');
	}

	/**
	 * The titles whose stem can be `$name`: itself, and itself with each
	 * media extension in lower and upper case. One `IN` list, the same on
	 * every database; mixed-case extensions match where the database ignores
	 * case (MySQL).
	 *
	 * @return string[]
	 */
	private function titlesFor(string $name): array
	{
		$titles = [$name];
		foreach ($this->mediaExtensions() as $extension) {
			$titles[] = $name . $extension;
			$titles[] = $name . strtoupper($extension);
		}

		return array_values(array_unique($titles));
	}

	/**
	 * Lower-case extensions, with their dot, of every file Lychee imports.
	 *
	 * @return string[]
	 */
	private function mediaExtensions(): array
	{
		return array_values(array_unique([
			...FileExtensionService::SUPPORTED_IMAGE_FILE_EXTENSIONS,
			...FileExtensionService::SUPPORTED_VIDEO_FILE_EXTENSIONS,
			...FileExtensionService::CONVERTIBLE_RAW_EXTENSIONS,
			...$this->file_extension_service->getSanitizedAcceptedRawFileExtensions(),
		]));
	}

	/**
	 * The owner of the photo or an admin, with a trusted upload (Q-134-03).
	 * Never a guest: their upload is owned by the album owner and may be
	 * trusted (`guest_upload_trust_level`), but the guest owns nothing.
	 */
	private function mayVersion(InitDTO $state, Photo $candidate): bool
	{
		if ($state->import_mode->is_guest_upload || $state->upload_trust_level !== UserUploadTrustLevel::TRUSTED) {
			return false;
		}

		return $candidate->owner_id === $state->intended_owner_id ||
			User::query()->find($state->intended_owner_id)?->may_administrate === true;
	}
}
