<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Photo\Pipes\Version;

use App\DTO\PhotoCreate\VersionDTO;
use App\Metadata\Extractor;
use App\Models\Photo;
use App\Services\BucketKeys;

/**
 * Feature 134 (FR-134-11, Q-134-04): the photo describes the image it shows.
 *
 * The fields that come from the file are overwritten from the new one; a
 * field the file lacks becomes empty. Unlike `HydrateMetadata`, which only
 * fills empty fields, nothing the user set is read from the file: title,
 * description, tags, licence, ratings and album values are kept. The live
 * video and its content id stay (Q-134-10). The scan statuses are reset, the
 * scans run again on the new image (FR-134-12).
 */
class RefreshFileMetadata extends AbstractVersionPipe
{
	protected function execute(VersionDTO $state, \Closure $next): VersionDTO
	{
		self::refresh($state->photo, $state->exif_info);

		return $next($state);
	}

	/**
	 * Shared with making an older version current (FR-134-16).
	 */
	public static function refresh(Photo $photo, Extractor $exif): void
	{
		$photo->mime_type = $exif->mime_type;
		$photo->iso = $exif->iso;
		$photo->aperture = $exif->aperture;
		$photo->make = $exif->make;
		$photo->model = $exif->model;
		$photo->lens = $exif->lens;
		$photo->shutter = $exif->shutter;
		$photo->focal = $exif->focal;
		$photo->duration = $exif->duration;
		$photo->fps = $exif->fps;
		$photo->taken_at = $exif->taken_at;
		$photo->initial_taken_at = $exif->taken_at;
		// FR-092-01: assigned at every write of `taken_at`.
		$photo->taken_key = BucketKeys::takenKey($photo->taken_at);
		$photo->latitude = $exif->latitude;
		$photo->longitude = $exif->longitude;
		$photo->altitude = $exif->altitude;
		// Feature 131 (FR-131-02): the file's position is its backup too, so an edited one is replaced.
		$photo->initial_latitude = $exif->latitude;
		$photo->initial_longitude = $exif->longitude;
		$photo->initial_altitude = $exif->altitude;
		$photo->img_direction = $exif->img_direction;
		// Decoded again from the position when location decoding is on.
		$photo->location = $exif->location;
		$photo->is_360 = $exif->is_360;
		$photo->pano_full_width = $exif->pano_full_width;
		$photo->pano_full_height = $exif->pano_full_height;
		$photo->pano_crop_left = $exif->pano_crop_left;
		$photo->pano_crop_top = $exif->pano_crop_top;
		$photo->face_scan_status = null;
		$photo->face_count = 0;
		$photo->nsfw_status = null;
	}

	protected function getSpanName(): string
	{
		return 'photo.version.refresh_file_metadata';
	}
}
