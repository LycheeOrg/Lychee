<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2027 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Actions\Search\Strategies;

use App\Contracts\Search\PhotoSearchTokenStrategy;
use App\DTO\Search\SearchToken;
use App\Models\Photo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Handles `date:` search tokens.
 *
 * Compares the day the photo was taken in the zone it was taken in, as the
 * gallery shows it: `taken_at` itself is stored in UTC, which may be the day
 * before or after.
 *
 * Exact:  `date:2024-05-01`    → WHERE SUBSTR(photos.taken_key, 1, 10) = '2024-05-01'
 * Range:  `date:>2024-01-01`   → WHERE SUBSTR(photos.taken_key, 1, 10) > '2024-01-01'
 *         `date:<=2024-12-31`  → WHERE SUBSTR(photos.taken_key, 1, 10) <= '2024-12-31'
 *
 * Multiple date: tokens are ANDed together by the dispatch loop.
 */
class DateStrategy implements PhotoSearchTokenStrategy
{
	/**
	 * @param Builder<Photo> $query
	 */
	public function apply(Builder $query, SearchToken $token): void
	{
		$query->where(DB::raw('SUBSTR(photos.taken_key, 1, 10)'), $token->operator ?? '=', $token->value);
	}
}
