<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Search\Strategies;

use App\Actions\Search\Strategies\Traits\EscapesLikeWildcards;
use App\Contracts\Search\PhotoSearchTokenStrategy;
use App\DTO\Search\SearchToken;
use App\Models\Photo;
use Illuminate\Database\Eloquent\Builder;

/**
 * Handles plain-text search tokens (modifier = null).
 *
 * Matches the value against the given photo columns and tags.name using
 * LIKE '%value%': title, description, location and model, less the ones the
 * viewer is not shown ({@see \App\DTO\Search\SearchableFields::plainTextColumns()}).
 * All fields are OR-ed within the group so that a single plain-text term
 * can match any of these columns.
 */
class PlainTextStrategy implements PhotoSearchTokenStrategy
{
	use EscapesLikeWildcards;

	/**
	 * @param list<string> $columns the photo columns to compare the term with
	 */
	public function __construct(
		private readonly array $columns,
	) {
	}

	/**
	 * @param Builder<Photo> $query
	 */
	public function apply(Builder $query, SearchToken $token): void
	{
		$value = $this->escapeLike($token->value);
		$pattern = '%' . $value . '%';

		$query->where(function (Builder $q) use ($pattern): void {
			foreach ($this->columns as $column) {
				$q->orWhereRaw($this->likeSql($column), [$pattern]);
			}
			$q->orWhereHas('tags', fn (Builder $tq) => $tq->whereRaw($this->likeSql('name'), [$pattern]));
		});
	}
}
