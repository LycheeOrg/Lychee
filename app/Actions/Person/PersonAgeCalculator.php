<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Person;

use App\DTO\PersonAge;
use Carbon\CarbonInterface;

/**
 * Age of a person on a calendar date (Feature 128, FR-128-07). Pure.
 *
 * Only the calendar dates count: the birthdate's, and the reference's in its own time zone.
 * A 29 February birthday turns a year older on 1 March in non-leap years.
 */
class PersonAgeCalculator
{
	/**
	 * @param CarbonInterface $birthdate    birthdate (1 January of the year when $is_year_only)
	 * @param bool            $is_year_only whether only the birth year is known
	 * @param CarbonInterface $on           reference date (photo taken date or today)
	 *
	 * @return PersonAge|null null when the reference date is before the birth
	 */
	public static function compute(CarbonInterface $birthdate, bool $is_year_only, CarbonInterface $on): ?PersonAge
	{
		if ($is_year_only) {
			return self::fromYear($birthdate->year, $on->year);
		}

		return self::fromDate($birthdate, $on);
	}

	private static function fromYear(int $birth_year, int $year): ?PersonAge
	{
		$years = $year - $birth_year;

		return $years < 0 ? null : new PersonAge(years: $years, months: null, is_approximate: true);
	}

	private static function fromDate(CarbonInterface $birthdate, CarbonInterface $on): ?PersonAge
	{
		// Months completed since the birth: the current month counts once its day reaches the birth day.
		$months = ($on->year - $birthdate->year) * 12 + ($on->month - $birthdate->month) - ($on->day < $birthdate->day ? 1 : 0);
		// Years completed: a 29 February birthday is not reached on 28 February, reached on 1 March.
		$years = $on->year - $birthdate->year - (self::monthDay($on) < self::monthDay($birthdate) ? 1 : 0);

		if ($years < 0 || $months < 0) {
			return null;
		}

		return new PersonAge(years: $years, months: $years === 0 ? $months : null, is_approximate: false);
	}

	private static function monthDay(CarbonInterface $date): int
	{
		return $date->month * 100 + $date->day;
	}
}
