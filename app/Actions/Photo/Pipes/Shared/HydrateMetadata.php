<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Photo\Pipes\Shared;

use App\Contracts\PhotoCreate\SharedPipe;
use App\DTO\PhotoCreate\DuplicateDTO;
use App\DTO\PhotoCreate\StandaloneDTO;
use App\Models\Tag;
use App\Services\BucketKeys;

/**
 * Hydrates meta-info of the media file from the
 * {@link AddStrategyParameters::$exif_info} attribute of the associated
 * {@link AddStrategyParameters} object into the associated {@link Photo}
 * object.
 *
 * Meta information is conditionally copied if and only if the target
 * attribute of the {@link Photo} object is null or empty and the
 * meta-info is not.
 * This way this method is usable by {@link AddStandaloneStrategy} and
 * {@link AddDuplicateStrategy}.
 * For a freshly created {@link Photo} object (with empty attributes)
 * all available meta-data is hydrated, but for an already existing
 * {@link Photo} object existing attributes are not overwritten.
 */
class HydrateMetadata implements SharedPipe
{
	public function handle(DuplicateDTO|StandaloneDTO $state, \Closure $next): DuplicateDTO|StandaloneDTO
	{
		if ($state->photo->title === null) {
			$state->photo->title = $state->exif_info->title !== null
				? mb_substr($state->exif_info->title, 0, 100, 'UTF-8')
				: null;
		}
		if ($state->photo->description === null) {
			$state->photo->description = $state->exif_info->description;
		}
		if (count($state->photo->tags) === 0) {
			$state->tags = Tag::from($state->exif_info->tags);
		}
		if ($state->photo->mime_type === null) {
			$state->photo->mime_type = $state->exif_info->mime_type;
		}
		if ($state->photo->iso === null) {
			$state->photo->iso = $state->exif_info->iso;
		}
		if ($state->photo->aperture === null) {
			$state->photo->aperture = $state->exif_info->aperture;
		}
		if ($state->photo->make === null) {
			$state->photo->make = $state->exif_info->make;
		}
		if ($state->photo->model === null) {
			$state->photo->model = $state->exif_info->model;
		}
		if ($state->photo->lens === null) {
			$state->photo->lens = $state->exif_info->lens;
		}
		if ($state->photo->shutter === null) {
			$state->photo->shutter = $state->exif_info->shutter;
		}
		if ($state->photo->focal === null) {
			$state->photo->focal = $state->exif_info->focal;
		}
		if ($state->photo->duration === null) {
			$state->photo->duration = $state->exif_info->duration;
		}
		if ($state->photo->fps === null) {
			$state->photo->fps = $state->exif_info->fps;
		}
		if ($state->photo->taken_at === null) {
			$state->photo->taken_at = $state->exif_info->taken_at;
			$state->photo->initial_taken_at = $state->exif_info->taken_at;
		}
		// FR-092-01: assigned at every write of `taken_at`.
		$state->photo->taken_key = BucketKeys::takenKey($state->photo->taken_at);
		// FR-131-02: the file's position and its backup are written together,
		// and only to a photo that has neither, so a resync never refills a
		// position the user edited or removed (ADR-131-01).
		if ($state->photo->latitude === null && $state->photo->initial_latitude === null) {
			$state->photo->latitude = $state->exif_info->latitude;
			$state->photo->longitude = $state->exif_info->longitude;
			$state->photo->altitude = $state->exif_info->altitude;
			$state->photo->initial_latitude = $state->exif_info->latitude;
			$state->photo->initial_longitude = $state->exif_info->longitude;
			$state->photo->initial_altitude = $state->exif_info->altitude;
		}
		if ($state->photo->img_direction === null) {
			$state->photo->img_direction = $state->exif_info->img_direction;
		}
		if ($state->photo->location === null) {
			$state->photo->location = $state->exif_info->location;
		}
		if ($state->photo->live_photo_content_id === null) {
			$state->photo->live_photo_content_id = $state->exif_info->live_photo_content_id;
		}
		if ($state->photo->is_360 === null) {
			$state->photo->is_360 = $state->exif_info->is_360;
			$state->photo->pano_full_width = $state->exif_info->pano_full_width;
			$state->photo->pano_full_height = $state->exif_info->pano_full_height;
			$state->photo->pano_crop_left = $state->exif_info->pano_crop_left;
			$state->photo->pano_crop_top = $state->exif_info->pano_crop_top;
		}

		return $next($state);
	}
}