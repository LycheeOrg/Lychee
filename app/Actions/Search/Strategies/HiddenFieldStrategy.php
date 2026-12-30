<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Search\Strategies;

use App\Contracts\Search\PhotoSearchTokenStrategy;
use App\DTO\Search\SearchToken;
use App\Models\Photo;
use Illuminate\Database\Eloquent\Builder;

/**
 * Takes the place of a field modifier (`location:`, `make:`, `title:` …)
 * whose field the viewer is not shown ({@see \App\DTO\Search\SearchableFields}):
 * the token matches nothing.
 */
class HiddenFieldStrategy implements PhotoSearchTokenStrategy
{
	/**
	 * @param Builder<Photo> $query
	 */
	public function apply(Builder $query, SearchToken $token): void
	{
		$query->whereRaw('1 = 0');
	}
}
