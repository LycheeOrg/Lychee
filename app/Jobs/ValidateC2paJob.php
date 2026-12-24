<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Jobs;

use App\Actions\Photo\C2pa\C2paVerdictOfPhoto;
use App\Actions\Photo\C2pa\MarkC2paFileModified;
use App\Actions\Photo\C2pa\SaveC2paVerdict;
use App\Actions\Photo\C2pa\StoredFileState;
use App\Enum\C2paCheckMode;
use App\Enum\C2paFailure;
use App\Enum\SizeVariantType;
use App\Events\PhotoSaved;
use App\Image\Files\FlysystemFile;
use App\Image\Files\NativeLocalFile;
use App\Image\Files\TemporaryLocalFile;
use App\Metadata\C2pa\C2paValidator;
use App\Metadata\C2pa\C2paVerdict;
use App\Models\Photo;
use App\Models\SizeVariant;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Validates the Content Credentials of a stored file (Feature 138,
 * FR-138-16, FR-138-18): the backfill of photos imported before, the retry
 * of files that could not be checked, and the re-check after the trust
 * lists changed.
 *
 * It takes the size variant to check (D16), chosen by
 * {@see \App\Actions\Photo\C2pa\C2paBackfillCandidates}; a variant no
 * longer current when the job runs, or whose photo is in the trash, is left
 * alone. The file is read through a temporary local copy when it is not on
 * a local disk. It is the stored one, not the upload: the row says so
 * (`is_upload_check = false`), and when the hash of an ORIGINAL differs from
 * the one it was uploaded with, that Lychee rewrote it.
 *
 * Lychee may rewrite the file while it is checked. The rewrite flags the row
 * right after it wrote the file, but there may be no row yet: the job looks
 * at the file again once its row is stored and then flags it itself. A
 * re-check stores nothing for a file rewritten meanwhile.
 *
 * The backfill only fills: a verdict stored meanwhile is kept. The job
 * never throws for a file it cannot check: it records why.
 */
class ValidateC2paJob implements ShouldQueue
{
	use Dispatchable;
	use InteractsWithQueue;
	use Queueable;
	use SerializesModels;

	public function __construct(
		public int $size_variant_id,
		public C2paCheckMode $mode = C2paCheckMode::UNCHECKED,
	) {
	}

	public function handle(C2paValidator $validator, SaveC2paVerdict $save_c2pa_verdict, C2paVerdictOfPhoto $verdicts, MarkC2paFileModified $mark_c2pa): void
	{
		if (!$validator->isAvailable()) {
			return;
		}

		// Taken before the variant and its hashes are read: a rewrite from here on is noticed.
		$file_before = StoredFileState::of($this->size_variant_id);

		// Current version only (`CurrentVersionScope`); no photo when it is in the trash.
		$variant = SizeVariant::query()->with(['photo', 'version_checksum'])->find($this->size_variant_id);
		$photo = $variant?->photo;
		if ($variant === null || $photo === null) {
			return;
		}

		$is_recheck = $this->mode === C2paCheckMode::RECHECK;
		if (!$is_recheck && !$save_c2pa_verdict->isBackfillPending($variant->id)) {
			return;
		}

		try {
			$had_manifest = $verdicts->hasManifest($photo->id);
			$verdict = $this->validate($variant, $photo, $validator);
			if ($is_recheck && $file_before->isRewrittenIn(StoredFileState::of($variant->id))) {
				return;
			}

			$is_written = $is_recheck
				? $save_c2pa_verdict->recheck($variant->id, $verdict)
				: $save_c2pa_verdict->backfill($variant->id, $verdict, self::isKnownToBeRewritten($variant));
			if ($is_written && $file_before->isRewrittenIn(StoredFileState::of($variant->id))) {
				$mark_c2pa->do($variant);
			}
			// The cached photo tiers carry `has_c2pa` (FR-138-12).
			PhotoSaved::dispatchIf($is_written && $had_manifest !== $verdicts->hasManifest($photo->id), [$photo->id]);
		} catch (\Throwable $e) {
			self::warn($photo, 'store', null, $e);
		}
	}

	private function validate(SizeVariant $variant, Photo $photo, C2paValidator $validator): C2paVerdict
	{
		$local = null;
		try {
			$file = $variant->getFile();
			if (!$file->exists()) {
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
	 * Whether the stored file is known not to be the upload: it is an
	 * ORIGINAL whose hash is no longer the one of the upload (Feature 136).
	 * A RAW is stored as uploaded; a rewrite that left both hashes equal
	 * cannot be told.
	 */
	private static function isKnownToBeRewritten(SizeVariant $variant): bool
	{
		$hashes = $variant->version_checksum;

		return $variant->type === SizeVariantType::ORIGINAL && $hashes !== null && $hashes->checksum !== $hashes->original_checksum;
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
