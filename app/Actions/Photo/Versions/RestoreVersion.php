<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Photo\Versions;

use App\Actions\Photo\PhotoFileLock;
use App\Actions\Photo\Pipes\Shared;
use App\Actions\Photo\Pipes\Standalone;
use App\Actions\Photo\Pipes\Version;
use App\Actions\Photo\Pipes\Version\PromoteVersion;
use App\Actions\Photo\Pipes\Version\RefreshFileMetadata;
use App\DTO\PhotoCreate\VersionDTO;
use App\Enum\SizeVariantType;
use App\Enum\UserUploadTrustLevel;
use App\Image\Files\FlysystemFile;
use App\Image\Files\NativeLocalFile;
use App\Image\Files\TemporaryLocalFile;
use App\Image\StreamStat;
use App\Metadata\Extractor;
use App\Models\Photo;
use App\Models\PhotoVersionChecksum;
use App\Models\SizeVariant;
use App\Models\User;
use App\Services\Telemetry\TraceService;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Pipeline\Pipeline;

/**
 * Feature 134 (FR-134-16, API-134-03, TE-134-03): makes an older version of
 * a photo current again.
 *
 * Under the photo's file lock, version `k` moves to 0 and versions 0 … k-1
 * move up by one ({@see VersionShifter::restore()}, the RAW rule included).
 * The photo then describes the restored image as after an upload: its
 * metadata and checksums are read from the restored original, and the data
 * derived from the image is made again.
 */
class RestoreVersion
{
	public function __construct(
		private readonly VersionShifter $shifter,
		private readonly DiscardPendingVersion $pending_cleanup,
		private readonly TraceService $trace,
		private readonly VersionChecksums $checksums,
	) {
	}

	/**
	 * @throws ModelNotFoundException version `$version` has no original
	 * @throws LockTimeoutException   the files of the photo are being changed
	 */
	public function do(Photo $photo, int $version, User $user): Photo
	{
		$photo_id = $photo->id;

		return $this->trace->traceMethod('photo.restore_version', function () use ($photo_id, $version, $user): Photo {
			$dto = resolve(PhotoFileLock::class)->hold($photo_id, fn (): VersionDTO => $this->restoreUnderLock($photo_id, $version, $user));

			try {
				// What follows dispatches jobs that take the file lock themselves.
				app(Pipeline::class)
					->send($dto)
					->through([
						Version\ForgetPreviousImageData::class,
						Shared\StoreLightroomEdit::class,
						Shared\GeodecodeLocation::class,
						Shared\ExtractColourPalette::class,
						Version\AnnounceVersion::class,
						Standalone\AutoScanFacesOnUpload::class,
						Standalone\AutoScanNsfwOnUpload::class,
					])
					->thenReturn();
			} finally {
				if ($dto->source_file instanceof TemporaryLocalFile) {
					$dto->source_file->delete();
				}
			}

			return Photo::query()->with(['size_variants', 'albums.access_permissions'])->findOrFail($photo_id);
		});
	}

	/**
	 * A version kept before its hashes were (DO-134-09): the file as received
	 * is not known apart, so both are the restored original's.
	 */
	private static function hashesOf(NativeLocalFile $file): PhotoVersionChecksum
	{
		$checksum = StreamStat::createFromLocalFile($file)->checksum;

		return new PhotoVersionChecksum(['checksum' => $checksum, 'original_checksum' => $checksum]);
	}

	private function restoreUnderLock(string $photo_id, int $version, User $user): VersionDTO
	{
		$photo = Photo::query()->findOrFail($photo_id);
		$original = SizeVariant::allVersions()
			->where('photo_id', '=', $photo_id)
			->where('version', '=', $version)
			->where('type', '=', SizeVariantType::ORIGINAL)
			->firstOrFail();
		$this->pending_cleanup->do($photo_id);

		$source = self::toLocalFile($original->getFile(), $photo);
		$exif = Extractor::createFromFile($source, \Safe\filemtime($source->getRealPath()));
		$dto = new VersionDTO(
			photo: $photo,
			source_file: $source,
			exif_info: $exif,
			album: null,
			intended_owner_id: $user->id,
			upload_trust_level: $photo->upload_trust_level ?? UserUploadTrustLevel::TRUSTED,
			shall_import_via_symlink: false,
			shall_delete_imported: false,
			shall_rename_photo_title: false,
			apply_watermark: null,
		);
		$dto->previous_dates = [$photo_id => [
			'created_at' => $photo->getRawOriginal('created_at'),
			'taken_key' => $photo->getRawOriginal('taken_key'),
		]];

		RefreshFileMetadata::refresh($photo, $exif);
		// FR-134-16, DO-134-09: the pair kept when this version stopped being current; the switch keeps the
		// replaced one, and this version's leaves the table as it becomes current again.
		$hashes = $this->checksums->kept($original->id) ?? self::hashesOf($source);
		$photo->checksum = $hashes->checksum;
		$photo->original_checksum = $hashes->original_checksum;
		PromoteVersion::switchVersion($photo, function () use ($photo_id, $version, $original): void {
			$this->checksums->forget($original->id);
			$this->shifter->restore($photo_id, $version);
		});

		return $dto;
	}

	/**
	 * The file itself on a local disk, a temporary copy otherwise (S3).
	 */
	private static function toLocalFile(FlysystemFile $file, Photo $photo): NativeLocalFile
	{
		if ($file->isLocalFile()) {
			return $file->toLocalFile();
		}

		// @codeCoverageIgnoreStart
		$local = new TemporaryLocalFile($file->getOriginalExtension(), $photo->title ?? '');
		$local->write($file->read(), false, $photo->mime_type);

		return $local;
		// @codeCoverageIgnoreEnd
	}
}
