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
use Illuminate\Contracts\Container\BindingResolutionException;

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
	 * Rotates the photo and re-generates all size variants.
	 *
	 * Only this photo changes (Feature 136, FR-136-05, ADR-136-01): another
	 * photo with the same stored hash has files of its own, or shares the old
	 * ones, which the delete keeps for it (FR-136-09).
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
			$size_variant_factory->createSizeVariants();
		} catch (\Throwable $t) {
			// Don't re-throw the exception, because we do not want the
			// rotation operation to fail completely only due to missing size
			// variants.
			// There are just too many options why the creation of size
			// variants may fail.
			Handler::reportSafely($t);
		}

		return $this->photo;
	}
}