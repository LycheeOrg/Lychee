<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Search\Strategies;

use App\Constants\PhotoAlbum as PA;
use App\Contracts\Search\PhotoSearchTokenStrategy;
use App\DTO\Search\SearchToken;
use App\Models\User;
use App\Policies\AlbumPolicy;
use App\Policies\AlbumQueryPolicy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as BaseBuilder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * Handles `label:<colour>` and `cull:<status>` search tokens (Feature 129,
 * FR-129-17): photos with a `photo_album` row carrying that value in an album
 * whose culling values the viewer may see (and may access). Registered on Pro
 * only; elsewhere the parser keeps the token as plain text.
 */
class CullingValueStrategy implements PhotoSearchTokenStrategy
{
	/**
	 * @param string                                                              $column `cull_status` or `colour_label`
	 * @param \Closure(string): (\App\Enum\CullStatus|\App\Enum\ColourLabel|null) $parse  the token value, or null when it is not accepted
	 */
	public function __construct(
		private readonly string $column,
		private readonly \Closure $parse,
	) {
	}

	/**
	 * @param Builder<\App\Models\Photo> $query
	 */
	public function apply(Builder $query, SearchToken $token): void
	{
		$value = ($this->parse)(strtolower($token->value));
		if ($value === null) {
			throw ValidationException::withMessages(['term' => "Unknown value '{$token->value}' for {$token->modifier?->value}:."]);
		}

		/** @var User|null $user */
		$user = Auth::user();
		$query->whereExists(fn (BaseBuilder $rows) => $rows
			->from(PA::PHOTO_ALBUM, 'culling_rows')
			->selectRaw('1')
			->whereColumn('culling_rows.photo_id', 'photos.id')
			->where('culling_rows.' . $this->column, '=', $value->value)
			->whereIn('culling_rows.album_id', function (BaseBuilder $albums) use ($user): void {
				$albums->select('albums.id')->from('albums');
				resolve(AlbumQueryPolicy::class)->appendCullingCuratorCondition($albums, $user, AlbumPolicy::getUnlockedAlbumIDs());
			}));
	}
}
