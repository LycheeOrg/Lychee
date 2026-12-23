<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Jobs;

use App\Actions\Photo\C2pa\SaveC2paVerdict;
use App\Enum\C2paCheckMode;
use App\Enum\C2paFailure;
use App\Events\PhotoSaved;
use App\Image\Files\FlysystemFile;
use App\Image\Files\NativeLocalFile;
use App\Image\Files\TemporaryLocalFile;
use App\Metadata\C2pa\C2paValidator;
use App\Metadata\C2pa\C2paVerdict;
use App\Models\Photo;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Validates the Content Credentials of a stored photo (Feature 138,
 * FR-138-16, FR-138-18): the backfill of photos imported before, the retry
 * of those that could not be checked, and the re-check after the trust
 * lists changed.
 *
 * It reads the RAW size variant when there is one, else the ORIGINAL (D2),
 * through a temporary local copy when the file is not on a local disk. The
 * file is the stored one, not the upload: the row says so
 * (`is_upload_check = false`), and when the photo's checksum differs from
 * the one it was uploaded with, that Lychee rewrote it.
 *
 * The backfill only fills: a verdict stored meanwhile is kept. The job
 * never throws for a photo it cannot check: it records why.
 */
class ValidateC2paJob implements ShouldQueue
{
	use Dispatchable;
	use InteractsWithQueue;
	use Queueable;
	use SerializesModels;

	public function __construct(
		public string $photo_id,
		public C2paCheckMode $mode = C2paCheckMode::UNCHECKED,
	) {
	}

	public function handle(C2paValidator $validator, SaveC2paVerdict $save_c2pa_verdict): void
	{
		if (!$validator->isAvailable()) {
			return;
		}

		$photo = Photo::query()->with(['size_variants'])->find($this->photo_id);
		if ($photo === null) {
			return;
		}

		$is_recheck = $this->mode === C2paCheckMode::RECHECK;
		if (!$is_recheck && !$save_c2pa_verdict->isBackfillPending($photo->id)) {
			return;
		}

		try {
			$had_manifest = $save_c2pa_verdict->hasManifest($photo->id);
			$verdict = $this->validate($photo, $validator);
			$is_written = $is_recheck
				? $save_c2pa_verdict->recheck($photo->id, $verdict)
				: $save_c2pa_verdict->backfill($photo->id, $verdict, self::isKnownToBeRewritten($photo));
			// The cached photo tiers carry `has_c2pa` (FR-138-12).
			PhotoSaved::dispatchIf($is_written && $had_manifest !== ($verdict->state?->hasManifest() === true), [$photo->id]);
		} catch (\Throwable $e) {
			self::warn($photo, 'store', null, $e);
		}
	}

	private function validate(Photo $photo, C2paValidator $validator): C2paVerdict
	{
		$local = null;
		try {
			$file = ($photo->size_variants->getRaw() ?? $photo->size_variants->getOriginal())?->getFile();
			if ($file === null || !$file->exists()) {
				return self::unchecked($photo, C2paFailure::MISSING_FILE);
			}

			$local = $this->toLocalFile($file, $photo);
			$path = $local->getRealPath();
			if (!is_readable($path)) {
				return self::unchecked($photo, C2paFailure::UNREADABLE);
			}

			return $validator->validate($path);
		} catch (\Throwable $e) {
			return self::unchecked($photo, C2paFailure::UNREADABLE, $e);
		} finally {
			if ($local instanceof TemporaryLocalFile) {
				$local->delete();
			}
		}
	}

	/**
	 * The local file itself, or a temporary local copy of a file stored
	 * elsewhere (S3): the validator needs a path.
	 */
	private function toLocalFile(FlysystemFile $file, Photo $photo): NativeLocalFile
	{
		if ($file->isLocalFile()) {
			return $file->toLocalFile();
		}

		// @codeCoverageIgnoreStart
		$local = new TemporaryLocalFile($file->getOriginalExtension(), $photo->title);
		$local->write($file->read(), false, $photo->mime_type);

		return $local;
		// @codeCoverageIgnoreEnd
	}

	/**
	 * Whether the stored file is known not to be the upload: the checked
	 * file is the ORIGINAL and its checksum is no longer the one of the
	 * upload. A rewrite that left both checksums equal cannot be told.
	 */
	private static function isKnownToBeRewritten(Photo $photo): bool
	{
		return $photo->size_variants->getRaw() === null && $photo->checksum !== $photo->original_checksum;
	}

	private static function unchecked(Photo $photo, C2paFailure $failure, ?\Throwable $e = null): C2paVerdict
	{
		self::warn($photo, 'read', $failure, $e);

		return C2paVerdict::failed($failure);
	}

	private static function warn(Photo $photo, string $step, ?C2paFailure $failure, ?\Throwable $e): void
	{
		Log::warning('Content Credentials could not be validated', [
			'photo_id' => $photo->id,
			'step' => $step,
			'failure' => $failure?->value,
			'exception' => $e === null ? null : $e::class,
			'message' => $e?->getMessage(),
		]);
	}
}
