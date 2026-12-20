<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Http\Resources\Models\Utils;

use App\Models\Photo;
use App\Services\GpsModification;
use Illuminate\Support\Facades\Auth;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript()]
class PreComputedPhotoData extends Data
{
	public bool $is_video;
	public bool $is_raw;
	public bool $is_livephoto;
	public bool $is_360;
	public bool $is_camera_date;
	public bool $has_exif = false;
	public bool $has_location = false;
	public bool $is_taken_at_modified;
	// Feature 131 (FR-131-07): false while the coordinates are hidden from this viewer.
	public bool $is_gps_modified = false;
	public ?float $latitude = null;
	public ?float $longitude = null;
	public ?float $altitude = null;

	/**
	 * @param bool $is_livephoto whether the viewer receives the live video (Feature 121, FR-121-02)
	 */
	public function __construct(Photo $photo, bool $include_exif_data, bool $is_livephoto)
	{
		$this->is_video = $photo->isVideo();
		$this->is_raw = $photo->isRaw();
		$this->is_livephoto = $is_livephoto;
		$this->is_360 = $photo->is_360 === true;
		$this->is_camera_date = $photo->taken_at !== null;
		// if taken_at is null, it is for sure not modified.
		// if taken_at is not null, then it is modified if initial_taken_at is null or if taken_at is different from initial_taken_at.
		$this->is_taken_at_modified = $photo->taken_at !== null && ($photo->initial_taken_at === null || $photo->taken_at->notEqualTo($photo->initial_taken_at));
		if (!$include_exif_data) {
			return;
		}
		$this->has_exif = $this->genExifHash($photo) !== '';
		$this->has_location = $this->has_location($photo);
		$this->set_gps_coordinates($photo);
	}

	/**
	 * Feature 131 (FR-131-08): latitude and longitude, altitude is optional.
	 */
	private function has_location(Photo $photo): bool
	{
		return $photo->longitude !== null &&
			$photo->latitude !== null;
	}

	private function genExifHash(Photo $photo): string
	{
		$exif_hash = $photo->make;
		$exif_hash .= $photo->model;
		$exif_hash .= $photo->shutter;
		if (!$photo->isVideo()) {
			$exif_hash .= $photo->aperture;
			$exif_hash .= $photo->focal;
		}
		$exif_hash .= $photo->iso;

		return $exif_hash;
	}

	private function set_gps_coordinates(Photo $photo): void
	{
		if (request()->configs()->getValueAsBool('gps_coordinate_display') === false) {
			return;
		}
		if (Auth::guest() && request()->configs()->getValueAsBool('gps_coordinate_display_public') === false) {
			return;
		}

		$this->latitude = $photo->latitude;
		$this->longitude = $photo->longitude;
		$this->altitude = $photo->altitude;
		$this->is_gps_modified = GpsModification::isModified($photo);
	}
}
