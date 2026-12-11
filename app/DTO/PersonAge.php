<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\DTO;

/**
 * Age of a person on a given date (Feature 128, DO-128-02).
 *
 * - `years`: completed years (exact birthdate) or date year − birth year (year only).
 * - `months`: completed months, only for an exact birthdate under one year old.
 * - `is_approximate`: true when only the birth year is known.
 */
class PersonAge
{
	public function __construct(
		public readonly int $years,
		public readonly ?int $months,
		public readonly bool $is_approximate,
	) {
	}
}
