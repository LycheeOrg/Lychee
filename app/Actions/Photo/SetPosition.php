<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Photo;

use App\DTO\GpsEdit;
use App\Jobs\GeodecodeLocationJob;
use App\Models\Photo;
use App\Repositories\ConfigManager;
use Illuminate\Support\Facades\Log;

/**
 * Applies a position change to a photo (Feature 131, FR-131-03, FR-131-04,
 * ADR-131-01).
 *
 * {@see SetPosition::do()} runs before the save: a reset restores the
 * position read from the file, otherwise the edited values are taken as
 * they are, and a moved or removed position drops the place name decoded
 * for the old one. A null edit (the request did not send `is_gps_modified`)
 * leaves the photo untouched. `initial_*` is never changed here.
 *
 * {@see SetPosition::decodeLocation()} runs after the save, so the job reads
 * the new position: it queues the decoding of the new place name, and gives
 * the photo the name the job already wrote when it ran on the sync queue.
 */
readonly class SetPosition
{
	public function __construct(
		private ConfigManager $config_manager,
	) {
	}

	public function do(Photo $photo, ?GpsEdit $edit): void
	{
		if ($edit === null) {
			return;
		}

		$photo->latitude = $edit->is_modified ? $edit->latitude : $photo->initial_latitude;
		$photo->longitude = $edit->is_modified ? $edit->longitude : $photo->initial_longitude;
		$photo->altitude = $edit->is_modified ? $edit->altitude : $photo->initial_altitude;

		if ($photo->isDirty(['latitude', 'longitude'])) {
			$photo->location = null;
		}
	}

	/**
	 * Queues {@see GeodecodeLocationJob} when the saved photo moved to a new
	 * position and `location_decoding` is on. A dispatch failure is logged,
	 * as in the upload pipe, and never fails the edit.
	 *
	 * The job writes through its own query: the place name is read back so
	 * the response shows it when the job already ran (sync queue), and stays
	 * null while it is pending (FR-131-04).
	 */
	public function decodeLocation(Photo $photo): void
	{
		$shall_decode = $photo->wasChanged(['latitude', 'longitude']) &&
			$photo->latitude !== null &&
			$photo->longitude !== null &&
			$this->config_manager->getValueAsBool('location_decoding');

		if (!$shall_decode) {
			return;
		}

		try {
			GeodecodeLocationJob::dispatch($photo);
		} catch (\Exception $e) {
			// @codeCoverageIgnoreStart
			Log::error('Failed to dispatch GeodecodeLocationJob: ' . $e->getMessage());
			// @codeCoverageIgnoreEnd
		}

		$photo->location = $photo->fresh()?->location;
		$photo->syncOriginalAttribute('location');
	}
}
