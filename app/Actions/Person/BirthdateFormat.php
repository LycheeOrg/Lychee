<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Person;

use App\DTO\Birthdate;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use function Safe\preg_match;

/**
 * Wire format of a person's birthdate (Feature 128, FR-128-02, FR-128-05): `YYYY` or `YYYY-MM-DD`. Pure.
 */
class BirthdateFormat
{
	public const MIN_YEAR = 1000;

	private const string PATTERN = '/^(\d{4})(?:-(\d{2})-(\d{2}))?$/';

	/**
	 * @param mixed           $value input value
	 * @param CarbonInterface $today latest allowed date
	 *
	 * @return Birthdate|null null when the value is not a valid birthdate
	 */
	public static function parse(mixed $value, CarbonInterface $today): ?Birthdate
	{
		if (!is_string($value) || preg_match(self::PATTERN, $value, $matches) !== 1) {
			return null;
		}

		$year = (int) $matches[1];
		$is_year_only = !isset($matches[2]);
		$month = $is_year_only ? 1 : (int) $matches[2];
		$day = $is_year_only ? 1 : (int) $matches[3];

		if ($year < self::MIN_YEAR || !checkdate($month, $day, $year)) {
			return null;
		}

		// UTC: a day the application time zone skips keeps its components (CalendarDateCast).
		$date = Carbon::create($year, $month, $day, 0, 0, 0, 'UTC');
		$is_future = $is_year_only ? $year > $today->year : $date->toDateString() > $today->toDateString();

		return $is_future ? null : new Birthdate($date, $is_year_only);
	}

	public static function format(CarbonInterface $birthdate, bool $is_year_only): string
	{
		return $is_year_only ? $birthdate->format('Y') : $birthdate->toDateString();
	}
}
