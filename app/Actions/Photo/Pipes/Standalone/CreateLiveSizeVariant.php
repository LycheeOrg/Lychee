<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Photo\Pipes\Standalone;

use App\Actions\Photo\LiveVideo;
use App\DTO\PhotoCreate\StandaloneDTO;
use App\Enum\StorageDiskType;

/**
 * Feature 137 (FR-137-04): the video extracted from a Google Motion Photo
 * and placed by {@see PlaceGoogleMotionVideo} becomes the `LIVE` size
 * variant of the photo, on the disk of its original, with its hash.
 */
class CreateLiveSizeVariant extends AbstractStandalonePipe
{
	public function __construct(
		private readonly LiveVideo $live_video,
	) {
	}

	protected function execute(StandaloneDTO $state, \Closure $next): StandaloneDTO
	{
		if ($state->live_video_path === null) {
			return $next($state);
		}

		$this->live_video->attach(
			$state->photo,
			$state->live_video_path,
			$state->photo->size_variants->getOriginal()->storage_disk ?? StorageDiskType::LOCAL,
			$state->live_video_stat->bytes ?? 0,
			$state->live_video_stat?->checksum,
		);

		return $next($state);
	}

	protected function getSpanName(): string
	{
		return 'photo.create_live_size_variant';
	}
}
