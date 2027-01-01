<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2027 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Actions\Search\Strategies\Traits;

use Illuminate\Support\Facades\DB;

/**
 * Escapes the LIKE wildcard characters `%` and `_` (and the escape
 * character itself) using `!` as the escape character.
 *
 * Callers must use the escaped value with {@see self::likeSql()} (or another
 * predicate with an explicit `ESCAPE '!'` clause), otherwise the escaping has
 * no effect and `%`/`_` in the search value can still behave as wildcards.
 */
trait EscapesLikeWildcards
{
	private function escapeLike(string $value): string
	{
		return str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $value);
	}

	/**
	 * Case-insensitive match of `$column` with one bound pattern: `LIKE`
	 * ignores case on MySQL and SQLite, but not on PostgreSQL.
	 */
	private function likeSql(string $column): string
	{
		return $column . (DB::getDriverName() === 'pgsql' ? ' ILIKE' : ' LIKE') . " ? ESCAPE '!'";
	}
}
