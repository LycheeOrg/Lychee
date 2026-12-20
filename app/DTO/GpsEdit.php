<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\DTO;

use App\Services\GpsModification;

/**
 * A change of a photo's position from `PATCH /Photo` (Feature 131,
 * FR-131-03, ADR-131-01).
 *
 * `is_modified` false resets the position to the one read from the file
 * (the values are then ignored). `is_modified` true sets the given values,
 * null latitude and longitude removing the position. Values are rounded to
 * the precision of their columns.
 */
readonly class GpsEdit
{
	private function __construct(
		public bool $is_modified,
		public ?float $latitude,
		public ?float $longitude,
		public ?float $altitude,
	) {
	}

	public static function reset(): self
	{
		return new self(false, null, null, null);
	}

	public static function set(?float $latitude, ?float $longitude, ?float $altitude): self
	{
		return new self(
			true,
			GpsModification::roundLatitude($latitude),
			GpsModification::roundLongitude($longitude),
			GpsModification::roundAltitude($altitude),
		);
	}
}
