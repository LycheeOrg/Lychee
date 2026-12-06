<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Casts;

use Carbon\CarbonInterface;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A calendar date without a time zone (a birthdate, Feature 128): stored as `YYYY-MM-DD`,
 * read as midnight UTC, so a day the application time zone skips keeps its components.
 *
 * @implements CastsAttributes<Carbon|null,CarbonInterface|string|null>
 */
class CalendarDateCast implements CastsAttributes
{
	/**
	 * @param Model               $model      the model being cast
	 * @param string              $key        the attribute name
	 * @param mixed               $value      the database value
	 * @param array<string,mixed> $attributes all model attributes
	 */
	public function get($model, string $key, $value, array $attributes): ?Carbon
	{
		if ($value === null) {
			return null;
		}

		return Carbon::createFromFormat('!Y-m-d', substr((string) $value, 0, 10), 'UTC');
	}

	/**
	 * @param Model                       $model      the model being cast
	 * @param string                      $key        the attribute name
	 * @param CarbonInterface|string|null $value      the value to store
	 * @param array<string,mixed>         $attributes all model attributes
	 */
	public function set($model, string $key, $value, array $attributes): ?string
	{
		if ($value === null) {
			return null;
		}

		return $value instanceof CarbonInterface ? $value->format('Y-m-d') : substr($value, 0, 10);
	}
}
