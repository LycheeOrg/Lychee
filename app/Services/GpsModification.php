<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Services;

use App\Models\Photo;

/**
 * Feature 131 (FR-131-07, ADR-131-01): whether a photo's position differs
 * from the one read from its file, rounding to the column precision, and
 * writing the file's position to a photo (FR-131-02).
 *
 * Values are compared after rounding to the precision of their columns, so
 * float noise from casting the stored decimals never counts as an edit.
 */
final class GpsModification
{
	public const int LATITUDE_DECIMALS = 8;
	public const int LONGITUDE_DECIMALS = 8;
	public const int ALTITUDE_DECIMALS = 4;

	/**
	 * True when latitude, longitude or altitude differs from its `initial_*` value.
	 */
	public static function isModified(Photo $photo): bool
	{
		return self::roundLatitude($photo->latitude) !== self::roundLatitude($photo->initial_latitude) ||
			self::roundLongitude($photo->longitude) !== self::roundLongitude($photo->initial_longitude) ||
			self::roundAltitude($photo->altitude) !== self::roundAltitude($photo->initial_altitude);
	}

	/**
	 * Writes the position read from the file and its `initial_*` backup
	 * together, only to a photo that has neither: a position the user edited
	 * or removed is never refilled, nor an altitude read from a file without
	 * coordinates (FR-131-02). Used by the upload/resync pipe and
	 * `lychee:video_data`.
	 */
	public static function fillFromFile(Photo $photo, ?float $latitude, ?float $longitude, ?float $altitude): void
	{
		if (!self::hasNoPosition($photo)) {
			return;
		}

		$photo->latitude = $latitude;
		$photo->longitude = $longitude;
		$photo->altitude = $altitude;
		$photo->initial_latitude = $latitude;
		$photo->initial_longitude = $longitude;
		$photo->initial_altitude = $altitude;
	}

	public static function roundLatitude(?float $value): ?float
	{
		return self::round($value, self::LATITUDE_DECIMALS);
	}

	public static function roundLongitude(?float $value): ?float
	{
		return self::round($value, self::LONGITUDE_DECIMALS);
	}

	public static function roundAltitude(?float $value): ?float
	{
		return self::round($value, self::ALTITUDE_DECIMALS);
	}

	/**
	 * Neither a current position nor its backup.
	 */
	private static function hasNoPosition(Photo $photo): bool
	{
		return $photo->latitude === null &&
			$photo->initial_latitude === null &&
			$photo->altitude === null &&
			$photo->initial_altitude === null;
	}

	private static function round(?float $value, int $decimals): ?float
	{
		return $value === null ? null : round($value, $decimals);
	}
}
