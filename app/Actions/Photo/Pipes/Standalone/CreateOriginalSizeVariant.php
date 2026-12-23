<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Photo\Pipes\Standalone;

use App\Actions\Photo\Versions\VersionChecksums;
use App\DTO\ImageDimension;
use App\DTO\PhotoCreate\StandaloneDTO;
use App\Enum\SizeVariantType;
use App\Image\StreamStat;

class CreateOriginalSizeVariant extends AbstractStandalonePipe
{
	protected function execute(StandaloneDTO $state, \Closure $next): StandaloneDTO
	{
		/** @var StreamStat $stat */
		$stat = $state->stream_stat;
		// Create original size variant of photo
		// If the image has been loaded (and potentially auto-rotated)
		// take the dimension from the image.
		// As a fallback for media files from which no image could be extracted (e.g. unsupported file formats) we use the EXIF data.
		$image_dim = $state->source_image?->isLoaded() ?
			$state->source_image->getDimensions() :
			new ImageDimension($state->exif_info->width, $state->exif_info->height);

		$original = $state->photo->size_variants->create(
			SizeVariantType::ORIGINAL,
			$state->target_file->getRelativePath(),
			$image_dim,
			$stat->bytes
		);
		// Feature 136, FR-136-03: the stored file may differ from the upload (rotated while placed).
		resolve(VersionChecksums::class)->record($original, $stat->checksum, $state->original_checksum ?? $stat->checksum);

		return $next($state);
	}

	protected function getSpanName(): string
	{
		return 'photo.create_original_size_variant';
	}
}
