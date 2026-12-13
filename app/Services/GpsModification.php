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
 * from the one read from its file, and rounding to the column precision.
 *
 * Values are compared after rounding to the precision of their columns, so
 * float noise from casting the stored decimals never counts as an edit.
 */
final class GpsModification
{
	public const LATITUDE_DECIMALS = 8;
	public const LONGITUDE_DECIMALS = 8;
	public const ALTITUDE_DECIMALS = 4;

	/**
	 * True when latitude, longitude or altitude differs from its `initial_*` value.
	 */
	public static function isModified(Photo $photo): bool
	{
		return self::roundLatitude($photo->latitude) !== self::roundLatitude($photo->initial_latitude) ||
			self::roundLongitude($photo->longitude) !== self::roundLongitude($photo->initial_longitude) ||
			self::roundAltitude($photo->altitude) !== self::roundAltitude($photo->initial_altitude);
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

	private static function round(?float $value, int $decimals): ?float
	{
		return $value === null ? null : round($value, $decimals);
	}
}
