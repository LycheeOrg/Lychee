<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Photo\ResizeOriginal;

use App\Contracts\Models\AbstractSizeVariantNamingStrategy;
use App\DTO\CreateSizeVariantFlags;
use App\DTO\ImageDimension;
use App\Enum\ResizeSkipReason;
use App\Enum\SizeVariantType;
use App\Enum\StorageDiskType;
use App\Exceptions\MediaFileOperationException;
use App\Image\Files\FlysystemFile;
use App\Image\Files\NativeLocalFile;
use App\Image\Files\TemporaryLocalFile;
use App\Image\Handlers\ImageHandler;
use App\Image\ResizeTarget;
use App\Image\StreamStat;
use App\Metadata\TagCopier;
use App\Models\Photo;
use App\Models\SizeVariant;
use App\Repositories\ConfigManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Scales the original of a photo down to the auto-resize limits
 * (Feature 126, FR-126-02, FR-126-06, ADR-126-01).
 *
 * The resized image is written under a new file name on the disk of the
 * original. The original size variant row (same id) points to it only once
 * it is fully written, and the old file is deleted only after that commit:
 * a failure never loses the original (NFR-126-01).
 *
 * Never throws: failures are returned as {@see ResizeOutcome::failed()}.
 */
class ResizeOriginal
{
	public function __construct(
		private readonly Eligibility $eligibility,
		private readonly ConfigManager $config_manager,
		private readonly TagCopier $tag_copier,
	) {
	}

	public function do(Photo $photo, ResizeSettings $settings): ResizeOutcome
	{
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

		$old_file = $original->getFile();
		if (self::isSymlink($old_file)) {
			return ResizeOutcome::skipped(ResizeSkipReason::SYMLINK);
		}

		$source_copy = null;
		$resized = null;
		$new_file = null;
		try {
			$source_copy = $old_file->isLocalFile() ? null : self::downloadToTemporaryFile($old_file);
			$source = $source_copy ?? $old_file->toLocalFile();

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

			self::commit($photo, $original, $new_file, $dimension, $stat, $settings);
			// From here on the new file belongs to the row.
			$new_file = null;
			self::deleteQuietly($old_file);

			return ResizeOutcome::resized($dimension);
		} catch (\Throwable $e) {
			if ($new_file !== null) {
				self::deleteQuietly($new_file);
			}

			return ResizeOutcome::failed($e);
		} finally {
			if ($resized !== null) {
				self::deleteQuietly($resized);
			}
			if ($source_copy !== null) {
				self::deleteQuietly($source_copy);
			}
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

	private static function commit(Photo $photo, SizeVariant $original, FlysystemFile $new_file, ImageDimension $dimension, StreamStat $stat, ResizeSettings $settings): void
	{
		DB::transaction(function () use ($photo, $original, $new_file, $dimension, $stat, $settings): void {
			$original->short_path = $new_file->getRelativePath();
			$original->width = $dimension->width;
			$original->height = $dimension->height;
			$original->ratio = $dimension->getRatio();
			$original->filesize = $stat->bytes;
			$original->save();

			// `original_checksum` stays the fingerprint of the upload (Q-126-06 A).
			if ($settings->update_checksum) {
				$photo->checksum = $stat->checksum;
				$photo->save();
			}
		});
	}

	private static function deleteQuietly(FlysystemFile|NativeLocalFile $file): void
	{
		try {
			$file->delete();
		} catch (\Throwable $e) {
			Log::channel('jobs')->warning('Auto-resize could not delete a file.', ['exception' => $e]);
		}
	}
}
