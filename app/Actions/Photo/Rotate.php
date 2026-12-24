<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Photo;

use App\Actions\Photo\C2pa\MarkC2paFileModified;
use App\Actions\Photo\Versions\VersionChecksums;
use App\Contracts\Exceptions\LycheeException;
use App\Contracts\Models\AbstractSizeVariantNamingStrategy;
use App\Contracts\Models\SizeVariantFactory;
use App\DTO\CreateSizeVariantFlags;
use App\DTO\ImageDimension;
use App\Enum\SizeVariantType;
use App\Enum\StorageDiskType;
use App\Exceptions\Handler;
use App\Exceptions\Internal\FrameworkException;
use App\Exceptions\Internal\IllegalOrderOfOperationException;
use App\Exceptions\Internal\InvalidRotationDirectionException;
use App\Exceptions\Internal\LycheeAssertionError;
use App\Exceptions\Internal\LycheeDomainException;
use App\Exceptions\MediaFileUnsupportedException;
use App\Image\Files\FlysystemFile;
use App\Image\Handlers\ImageHandler;
use App\Image\StreamStat;
use App\Models\Photo;
use App\Models\SizeVariant;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Support\Collection;

class Rotate
{
	protected Photo $photo;
	/** @var int either `1` for counterclockwise or `-1` for clockwise rotation */
	protected int $direction;
	protected FlysystemFile $source_file;
	protected StorageDiskType $disk_file;
	protected AbstractSizeVariantNamingStrategy $naming_strategy;

	/**
	 * @throws MediaFileUnsupportedException     thrown, if rotation of $photo
	 *                                           is not supported
	 * @throws InvalidRotationDirectionException thrown if $direction neither
	 *                                           equals -1 nor 1
	 * @throws IllegalOrderOfOperationException
	 * @throws FrameworkException
	 */
	public function __construct(
		Photo $photo,
		int $direction,
		private readonly MarkC2paFileModified $mark_c2pa,
	) {
		try {
			if ($photo->isVideo()) {
				throw new MediaFileUnsupportedException('Rotation of a video is unsupported');
			}
			if ($photo->isLivePhoto()) {
				throw new MediaFileUnsupportedException('Rotation of a live photo is unsupported');
			}
			if ($photo->isRaw()) {
				throw new MediaFileUnsupportedException('Rotation of a raw photo is unsupported');
			}
			// Feature 082 (FR-082-07); checked on the photo read under its file lock (Feature 126, FR-126-15).
			if ($photo->is_360 === true) {
				throw new MediaFileUnsupportedException('360° photos cannot be rotated');
			}
			// direction is valid?
			if (($direction !== 1) && ($direction !== -1)) {
				throw new InvalidRotationDirectionException();
			}
			$this->photo = $photo;
			$this->direction = $direction;
			$this->source_file = $this->photo->size_variants->getOriginal()->getFile();
			$this->disk_file = $this->photo->size_variants->getOriginal()->storage_disk;

			$this->naming_strategy = resolve(AbstractSizeVariantNamingStrategy::class);
			$this->naming_strategy->setPhoto($this->photo);
		} catch (BindingResolutionException $e) {
			throw new FrameworkException("Laravel's container component", $e);
		}
	}

	/**
	 * Rotates the photo and its duplicates and re-generates all size variants.
	 *
	 * @return Photo the updated (i.e. rotated) photo
	 *
	 * @throws LycheeException
	 */
	public function do(): Photo
	{
		// Load the previous original image and rotate it
		$image = new ImageHandler();
		$image->load($this->source_file);
		try {
			$image->rotate(90 * $this->direction);
		} catch (LycheeDomainException $e) {
			throw LycheeAssertionError::createFromUnexpectedException($e);
		}

		// Feature 136, FR-136-05: the hashes go with the original's row, which is recreated below.
		$old_hashes = $this->photo->size_variants->getOriginal()?->version_checksum;
		$checksums = resolve(VersionChecksums::class);
		// Feature 138, FR-138-05: so does the verdict on the Content Credentials (D16).
		$c2pa_verdict = $this->mark_c2pa->takeVerdict($this->photo);

		// Delete all size variants from current photo, this will also take
		// care of erasing the actual "physical" files from storage.
		// This will bring photo entity into the same state as it would be if
		// we were importing a new photo.
		// This also deletes the original size variant
		$this->photo->size_variants->deleteAll();

		// We reset the photo of the naming strategy after the size
		// variants have been deleted, in case the naming strategy has based
		// its choice on the existing size variants.
		// As the photo has no size variants anymore, we must set the
		// extension manually from the source file we saved earlier.
		$this->naming_strategy->setPhoto($this->photo);
		$this->naming_strategy->setExtension($this->source_file->getExtension());

		// Create new target file for rotated original size variant,
		// and stream it into the final place
		$target_file = $this->naming_strategy->createFile(SizeVariantType::ORIGINAL, new CreateSizeVariantFlags(disk: $this->disk_file));
		/** @var StreamStat $stream_stat */
		$stream_stat = $image->save($target_file, true);

		// Re-create original size variant of photo
		$new_original_size_variant = $this->photo->size_variants->create(
			SizeVariantType::ORIGINAL,
			$target_file->getRelativePath(),
			$image->getDimensions(),
			$stream_stat->bytes
		);
		// The checksum has been changed due to rotation; the file as received is the same.
		$checksums->record($new_original_size_variant, $stream_stat->checksum, $old_hashes->original_checksum ?? $stream_stat->checksum);
		// The rotated file no longer matches the Content Credentials that were checked.
		$this->mark_c2pa->carryOver($c2pa_verdict, $new_original_size_variant);
		$this->photo->touch();

		// Re-create remaining size variants
		try {
			$size_variant_factory = resolve(SizeVariantFactory::class);
			$size_variant_factory->init($this->photo, $image, $this->naming_strategy);
			$new_size_variants = $size_variant_factory->createSizeVariants();
		} catch (\Throwable $t) {
			// Don't re-throw the exception, because we do not want the
			// rotation operation to fail completely only due to missing size
			// variants.
			// There are just too many options why the creation of size
			// variants may fail.
			Handler::reportSafely($t);
			$new_size_variants = new Collection();
		}
		// Add new original size variant to collection of newly created
		// size variants; we need this to correctly update the duplicates
		// below
		$new_size_variants->add($new_original_size_variant);

		// Deal with duplicates.  We simply update all of them to match.
		$duplicates = $old_hashes === null ? new Collection() : Photo::query()
			->whereIn('photos.id', $checksums->photosStoring($old_hashes->checksum))
			->get();
		/** @var Photo $duplicate */
		foreach ($duplicates as $duplicate) {
			$received = $duplicate->original_checksum ?? $stream_stat->checksum;
			$duplicate_c2pa_verdict = $this->mark_c2pa->takeVerdict($duplicate);
			// Note: It is not correct to simply update the existing size
			// variants of the duplicates.
			// Due to rotation the number and type of size variants may have
			// changed, too.
			// So we actually have to do a 3-way merge and update:
			//  1. delete size variants of the duplicates which do not exist
			//     anymore,
			//  2. update size variants of the duplicates which still exist,
			//     and
			//  3. add new size variants to duplicates which
			// haven't existed before.
			// For simplicity, we simply delete all size variants of the
			// duplicates and re-create them.
			// Deleting the size variants of the duplicates has also the
			// advantage that the actual files are erased from storage.
			$duplicate->size_variants->deleteAll();
			/** @var SizeVariant $new_size_variant */
			foreach ($new_size_variants as $new_size_variant) {
				$created = $duplicate->size_variants->create(
					$new_size_variant->type,
					$new_size_variant->short_path,
					new ImageDimension($new_size_variant->width, $new_size_variant->height),
					$new_size_variant->filesize
				);
				if ($created->type === SizeVariantType::ORIGINAL) {
					$checksums->record($created, $stream_stat->checksum, $received);
					$this->mark_c2pa->carryOver($duplicate_c2pa_verdict, $created);
				}
			}
			$duplicate->touch();
		}

		return $this->photo;
	}
}