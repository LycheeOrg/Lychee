<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Photo\ResizeOriginal;

use App\Actions\Photo\C2pa\MarkC2paFileModified;
use App\Actions\Photo\PhotoFileLock;
use App\Actions\Photo\Versions\VersionChecksums;
use App\Actions\SizeVariant\Delete as DeleteSizeVariants;
use App\Actions\SizeVariant\UnnamedPaths;
use App\Contracts\Models\AbstractSizeVariantNamingStrategy;
use App\DTO\CreateSizeVariantFlags;
use App\DTO\ImageDimension;
use App\Enum\ResizeSkipReason;
use App\Enum\SizeVariantType;
use App\Enum\StorageDiskType;
use App\Events\PhotoSaved;
use App\Exceptions\MediaFileOperationException;
use App\Image\Files\FlysystemFile;
use App\Image\Files\NativeLocalFile;
use App\Image\Files\TemporaryLocalFile;
use App\Image\Handlers\ImageHandler;
use App\Image\ImageHeader;
use App\Image\ResizeTarget;
use App\Image\SizeVariantDimensionHelpers;
use App\Image\StreamStat;
use App\Image\Watermarker;
use App\Metadata\TagCopier;
use App\Models\Photo;
use App\Models\PhotoVersionChecksum;
use App\Models\SizeVariant;
use App\Repositories\ConfigManager;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Scales the original of a photo down to the auto-resize limits
 * (Feature 126, FR-126-02, FR-126-06, ADR-126-01).
 *
 * The resized image is written under a new file name on the disk of the
 * original. The original size variant row (same id) points to it only once
 * it is fully written, and the old file is deleted only after that commit:
 * a failure never loses the original (NFR-126-01).
 *
 * Runs under the photo's file lock, on the photo read again once the lock is
 * held, and commits only over the rows it read (FR-126-15, ADR-126-04).
 *
 * Never throws: failures are returned as {@see ResizeOutcome::failed()}.
 */
readonly class ResizeOriginal
{
	/**
	 * Variants made from the original; placeholder and RAW are never touched.
	 */
	private const array GENERATED = [
		SizeVariantType::MEDIUM2X,
		SizeVariantType::MEDIUM,
		SizeVariantType::SMALL2X,
		SizeVariantType::SMALL,
		SizeVariantType::THUMB2X,
		SizeVariantType::THUMB,
	];

	public function __construct(
		private Eligibility $eligibility,
		private ConfigManager $config_manager,
		private TagCopier $tag_copier,
		private SizeVariantDimensionHelpers $dimension_helpers,
		private PhotoFileLock $file_lock,
		private MarkC2paFileModified $mark_c2pa,
		private UnnamedPaths $unnamed_paths,
	) {
	}

	public function do(Photo $photo, ResizeSettings $settings): ResizeOutcome
	{
		try {
			return $this->file_lock->hold($photo->id, fn (): ResizeOutcome => $this->resizeLocked($photo, $settings));
		} catch (LockTimeoutException) {
			return ResizeOutcome::skipped(ResizeSkipReason::BUSY);
		}
	}

	private function resizeLocked(Photo $photo, ResizeSettings $settings): ResizeOutcome
	{
		// Another writer may have changed the photo before the lock was taken,
		// or a delete sent it to the trash (the default scopes hide it).
		if (!Photo::query()->whereKey($photo->id)->exists()) {
			return ResizeOutcome::skipped(ResizeSkipReason::NO_ORIGINAL);
		}
		$photo->refresh();
		$skip = $this->eligibility->check($photo);
		if ($skip !== null) {
			return ResizeOutcome::skipped($skip);
		}

		/** @var SizeVariant $original eligibility guarantees it exists */
		$original = $photo->size_variants->getOriginal();
		$target = ResizeTarget::compute(new ImageDimension($original->width, $original->height), $settings->max_long_edge, $settings->max_short_edge);
		if ($target === null) {
			return ResizeOutcome::skipped(ResizeSkipReason::WITHIN_LIMITS);
		}

		$source_copy = null;
		$resized = null;
		$new_file = null;
		try {
			// Inside the guard: `getFile()` builds the disk, which may fail.
			$old_file = $original->getFile();
			if (self::isSymlink($old_file)) {
				return ResizeOutcome::skipped(ResizeSkipReason::SYMLINK);
			}

			$source_copy = $old_file->isLocalFile() ? null : self::downloadToTemporaryFile($old_file);
			$source = $source_copy ?? $old_file->toLocalFile();
			if (ImageHeader::ofFile($source->getPath())->animated) {
				return ResizeOutcome::skipped(ResizeSkipReason::ANIMATED);
			}

			$image = new ImageHandler();
			$image->load($source);
			$scaled = $image->cloneAndScale($target);
			$dimension = $scaled->getDimensions();
			$resized = new TemporaryLocalFile($old_file->getExtension());
			$scaled->save($resized, false, true);
			$this->copyMetadata($source, $resized, $dimension);

			$new_file = self::createTargetFile($old_file->getExtension(), $original->storage_disk ?? StorageDiskType::LOCAL);
			$stat = $new_file->write($resized->read(), true) ?? throw new MediaFileOperationException('No statistics for the resized original');
			$new_file->close();
			$resized->close();

			$old_watermarked = $original->short_path_watermarked;
			if (!self::commit($photo, $original, $new_file, $dimension, $stat, $settings)) {
				// A writer that bypassed the lock changed the rows: they stay its own.
				$this->deleteQuietly($new_file);

				return ResizeOutcome::skipped(ResizeSkipReason::CHANGED);
			}
			// From here on the new file belongs to the row.
			$new_file = null;
			$this->deleteUnlessNamed($old_file, $original->storage_disk ?? StorageDiskType::LOCAL);
			$this->afterResize($photo, $original, $dimension, $old_watermarked);
			// Feature 138, FR-138-05: the file no longer matches its Content Credentials.
			$this->mark_c2pa->do($original);

			return ResizeOutcome::resized($dimension);
		} catch (\Throwable $e) {
			if ($new_file !== null) {
				$this->deleteQuietly($new_file);
			}

			return ResizeOutcome::failed($e);
		} finally {
			if ($resized !== null) {
				$this->deleteQuietly($resized);
			}
			if ($source_copy !== null) {
				$this->deleteQuietly($source_copy);
			}
		}
	}

	/**
	 * Steps after the commit; each one logs and continues on failure:
	 * the resize itself is done.
	 */
	private function afterResize(Photo $photo, SizeVariant $original, ImageDimension $dimension, ?string $old_watermarked): void
	{
		self::attempt('prune the size variants', fn () => $this->pruneVariants($photo, $dimension));
		self::attempt('remake the watermarked original', fn () => $this->rewatermark($original, $old_watermarked));
		// Album sizes (RecomputeAlbumSizeJob) and listing caches follow the new file (FR-126-07).
		self::attempt('announce the photo change', fn () => PhotoSaved::dispatch([$photo->id]));
	}

	/**
	 * Deletes the variants a fresh upload of the resized file would not have
	 * produced (FR-126-04, Q-126-01 A), with their files and watermarked copies.
	 */
	private function pruneVariants(Photo $photo, ImageDimension $dimension): void
	{
		$ids = [];
		foreach (self::GENERATED as $type) {
			$variant = $photo->size_variants->getSizeVariant($type);
			$max_dim = $this->dimension_helpers->getMaxDimensions($type);
			if ($variant !== null && !$this->dimension_helpers->isLargeEnough($dimension, $max_dim, $type)) {
				$ids[] = $variant->id;
			}
		}

		if (count($ids) > 0) {
			new DeleteSizeVariants()->do($ids);
			$photo->load('size_variants');
		}
	}

	/**
	 * Replaces the watermarked copy of the original, when it had one (FR-126-05).
	 */
	private function rewatermark(SizeVariant $original, ?string $old_watermarked): void
	{
		if ($old_watermarked === null) {
			return;
		}

		$disk = $original->storage_disk ?? StorageDiskType::LOCAL;
		// Feature 136, FR-136-09: a row of another photo may still name the old copy.
		if ($this->unnamed_paths->of($disk, [$old_watermarked]) !== []) {
			Storage::disk($disk->value)->delete($old_watermarked);
		}
		resolve(Watermarker::class)->do($original);
	}

	private static function attempt(string $step, \Closure $callback): void
	{
		try {
			$callback();
		} catch (\Throwable $e) {
			Log::channel('jobs')->warning('Auto-resize could not ' . $step . '.', ['exception' => $e]);
		}
	}

	/**
	 * Originals imported as symbolic links point to the user's own files,
	 * which Lychee never rewrites (Q-126-03 A).
	 */
	private static function isSymlink(FlysystemFile $file): bool
	{
		return $file->isLocalFile() && is_link($file->toLocalFile()->getPath());
	}

	/**
	 * Remote originals (S3) are read from a local copy: exiftool needs a path.
	 */
	private static function downloadToTemporaryFile(FlysystemFile $file): TemporaryLocalFile
	{
		$copy = new TemporaryLocalFile($file->getExtension());
		$copy->write($file->read());
		$file->close();
		$copy->close();

		return $copy;
	}

	/**
	 * Metadata of the resized original (FR-126-03, Q-126-02 A).
	 *
	 * Imagick already kept it (`save(keep_metadata: true)`); exiftool, when
	 * available, copies it for GD and sets the EXIF pixel size for both.
	 * Without exiftool, GD output has none: logged, the resize stays.
	 */
	private function copyMetadata(NativeLocalFile $source, NativeLocalFile $resized, ImageDimension $dimension): void
	{
		if (!$this->config_manager->hasExiftool()) {
			if (!$this->config_manager->hasImagick()) {
				Log::channel('jobs')->warning('Auto-resize dropped the metadata of an original: GD cannot keep it and exiftool is not available.');
			}

			return;
		}

		try {
			$this->tag_copier->copy($source, $resized, $dimension, $this->config_manager->getValueAsString('exiftool_path'));
		} catch (\Throwable $e) {
			Log::channel('jobs')->warning('Auto-resize: exiftool could not copy the metadata of an original.', ['exception' => $e]);
		}
	}

	/**
	 * A file with a fresh random path: the naming strategy would otherwise
	 * reuse the path of the current original.
	 */
	private static function createTargetFile(string $extension, StorageDiskType $disk): FlysystemFile
	{
		$naming_strategy = resolve(AbstractSizeVariantNamingStrategy::class);
		$naming_strategy->setPhoto(null);
		$naming_strategy->setExtension($extension);

		return $naming_strategy->createFile(SizeVariantType::ORIGINAL, new CreateSizeVariantFlags(disk: $disk));
	}

	/**
	 * @return bool false, with nothing written, when the rows are no longer those the action read
	 */
	private static function commit(Photo $photo, SizeVariant $original, FlysystemFile $new_file, ImageDimension $dimension, StreamStat $stat, ResizeSettings $settings): bool
	{
		return DB::transaction(function () use ($photo, $original, $new_file, $dimension, $stat, $settings): bool {
			if (!self::isUnchanged($photo, $original)) {
				return false;
			}

			$original->short_path = $new_file->getRelativePath();
			$original->width = $dimension->width;
			$original->height = $dimension->height;
			$original->ratio = $dimension->getRatio();
			$original->filesize = $stat->bytes;
			// The old watermarked copy shows the old image: remade after the commit.
			$original->short_path_watermarked = null;
			$original->save();

			// `original_checksum` stays the fingerprint of the upload (Q-126-06 A).
			if ($settings->update_checksum) {
				resolve(VersionChecksums::class)->record($original, $stat->checksum, $original->version_checksum->original_checksum ?? $stat->checksum);
				$photo->touch();
			}

			return true;
		});
	}

	/**
	 * Whether the `ORIGINAL` row and its stored hash are still those the
	 * action read; both stay locked until the commit ends (FR-126-15,
	 * Q-126-16 A). The file lock does not stop every writer: it can expire
	 * under a long resize.
	 */
	private static function isUnchanged(Photo $photo, SizeVariant $original): bool
	{
		$row = SizeVariant::query()->whereKey($original->id)->lockForUpdate()->first();
		$checksum = PhotoVersionChecksum::query()->whereKey($original->id)->lockForUpdate()->value('checksum');

		return $row !== null &&
			$row->photo_id === $photo->id &&
			$row->short_path === $original->short_path &&
			$row->storage_disk === $original->storage_disk &&
			$checksum === $original->version_checksum?->checksum;
	}

	/**
	 * The old original, once the row names the new file: kept while a row of
	 * another photo still names it (Feature 136, FR-136-09). A failed lookup
	 * keeps it, with the warning of a failed delete.
	 */
	private function deleteUnlessNamed(FlysystemFile $file, StorageDiskType $disk): void
	{
		try {
			if ($this->unnamed_paths->of($disk, [$file->getRelativePath()]) !== []) {
				$file->delete();
			}
		} catch (\Throwable $e) {
			Log::channel('jobs')->warning('Auto-resize could not delete a file.', ['exception' => $e]);
		}
	}

	private function deleteQuietly(FlysystemFile|NativeLocalFile $file): void
	{
		try {
			$file->delete();
		} catch (\Throwable $e) {
			Log::channel('jobs')->warning('Auto-resize could not delete a file.', ['exception' => $e]);
		}
	}
}
