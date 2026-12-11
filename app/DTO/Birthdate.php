<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\DTO;

use Illuminate\Support\Carbon;

/**
 * A person's birthdate as entered (Feature 128, FR-128-02):
 * a full date, or a year only stored as 1 January of that year.
 */
class Birthdate
{
	public function __construct(
		public readonly Carbon $date,
		public readonly bool $is_year_only,
	) {
	}
}
