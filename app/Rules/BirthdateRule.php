<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Rules;

use App\Actions\Person\BirthdateFormat;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Carbon;

/**
 * A person's birthdate: `YYYY` or `YYYY-MM-DD`, a real date, not before year 1000, not after today (Feature 128, FR-128-02).
 */
final class BirthdateRule implements ValidationRule
{
	use ValidateTrait;

	/**
	 * {@inheritDoc}
	 */
	public function passes(string $attribute, mixed $value): bool
	{
		return BirthdateFormat::parse($value, Carbon::today()) !== null;
	}

	/**
	 * {@inheritDoc}
	 */
	public function message(): string
	{
		return ':attribute must be a year (YYYY) or a date (YYYY-MM-DD) between ' . BirthdateFormat::MIN_YEAR . ' and today.';
	}
}
