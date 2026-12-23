<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Actions\Search\Strategies;

use App\Actions\Search\Strategies\Traits\EscapesLikeWildcards;
use App\Contracts\Search\PhotoSearchTokenStrategy;
use App\DTO\Search\SearchToken;
use App\Models\Photo;
use Illuminate\Database\Eloquent\Builder;

/**
 * Handles `type:` search tokens.
 *
 * Matches the MIME type column with a LIKE '%value%' clause.
 * Example:  type:jpeg  → WHERE photos.mime_type LIKE '%jpeg%'
 */
class TypeStrategy implements PhotoSearchTokenStrategy
{
	use EscapesLikeWildcards;

	/**
	 * @param Builder<Photo> $query
	 */
	public function apply(Builder $query, SearchToken $token): void
	{
		$escaped = $this->escapeLike($token->value);
		$query->whereRaw("mime_type LIKE ? ESCAPE '!'", ['%' . $escaped . '%']);
	}
}
