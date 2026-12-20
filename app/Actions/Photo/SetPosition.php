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
 * {@see SetPosition::afterSave()} runs after the save, so the job reads the
 * new position: it makes sure the old place name is gone, queues the
 * decoding of the new one, and gives the photo the name the job already
 * wrote when it ran on the sync queue.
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
	 * When the saved photo moved or lost its position (FR-131-04):
	 *
	 * - clears `location` by query: the save writes changed attributes only,
	 *   so a `location` loaded as null was not written, and a decode of the
	 *   old position may have stored its name since the photo was loaded;
	 * - queues {@see GeodecodeLocationJob} for a new position while
	 *   `location_decoding` is on. A dispatch failure is logged, as in the
	 *   upload pipe, and never fails the edit.
	 */
	public function afterSave(Photo $photo): void
	{
		if (!$photo->wasChanged(['latitude', 'longitude'])) {
			return;
		}

		Photo::query()->where('id', '=', $photo->id)->update(['location' => null]);

		$shall_decode = $photo->latitude !== null &&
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

		$photo->location = $this->decodedLocation($photo);
		$photo->syncOriginalAttribute('location');
	}

	/**
	 * The job writes through its own query: the place name it already wrote
	 * (sync queue), null while it is pending. Only for the position just
	 * saved: a concurrent edit may have stored another one with its name.
	 */
	private function decodedLocation(Photo $photo): ?string
	{
		$stored = $photo->fresh();
		$is_saved_position = $stored?->latitude === $photo->latitude && $stored?->longitude === $photo->longitude;

		return $is_saved_position ? $stored?->location : null;
	}
}
