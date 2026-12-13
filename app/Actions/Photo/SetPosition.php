<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Photo;

use App\DTO\GpsEdit;
use App\Models\Photo;

/**
 * Applies a position change to a photo, without saving it (Feature 131,
 * FR-131-03, ADR-131-01): a reset restores the position read from the file,
 * otherwise the edited values are taken as they are. `initial_*` is never
 * changed here. A null edit (the request did not send `is_gps_modified`)
 * leaves the photo untouched.
 */
class SetPosition
{
	public function do(Photo $photo, ?GpsEdit $edit): void
	{
		if ($edit === null) {
			return;
		}

		$photo->latitude = $edit->is_modified ? $edit->latitude : $photo->initial_latitude;
		$photo->longitude = $edit->is_modified ? $edit->longitude : $photo->initial_longitude;
		$photo->altitude = $edit->is_modified ? $edit->altitude : $photo->initial_altitude;
	}
}
