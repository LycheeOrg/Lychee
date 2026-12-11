<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Http\Resources\Models;

use App\Actions\Person\PersonAgeCalculator;
use App\DTO\PersonAge;
use App\Models\Person;
use Carbon\CarbonInterface;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Age of a person on a date (Feature 128, DO-128-02).
 */
#[TypeScript()]
class PersonAgeResource extends Data
{
	public int $years;
	public ?int $months;
	public bool $is_approximate;

	public function __construct(PersonAge $age)
	{
		$this->years = $age->years;
		$this->months = $age->months;
		$this->is_approximate = $age->is_approximate;
	}

	/**
	 * Age of the person on the given date, or null when it may not be shown,
	 * the person has no birthdate, there is no date, or the date is before the birth.
	 *
	 * @param bool $is_visible result of {@see \App\Actions\Person\PersonalDataVisibility::canSeeAge()}
	 */
	public static function forPerson(Person $person, ?CarbonInterface $on, bool $is_visible): ?self
	{
		if (!$is_visible || $person->birthdate === null || !$on instanceof CarbonInterface) {
			return null;
		}

		$age = PersonAgeCalculator::compute($person->birthdate, $person->is_birthdate_year_only, $on);

		return $age === null ? null : new self($age);
	}
}
