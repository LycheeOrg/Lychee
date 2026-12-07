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
use App\Enum\CullingReach;
use App\Enum\CullingVisibility;
use App\Models\User;
use App\Policies\AlbumQueryPolicy;
use App\Repositories\ConfigManager;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as BaseBuilder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * Handles `label:<colour>` and `cull:<status>` search tokens (Feature 129,
 * FR-129-17): filters the `photo_album` row the search query already joins
 * (an album the viewer may search the photo in, within the origin's subtree
 * for album-scoped search) on that value, in an album whose culling values
 * the viewer receives (Q-129-31 A, Q-129-32). Several culling tokens hold on
 * the same row. On every edition (Q-129-28).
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

		$query->where(PA::PHOTO_ALBUM . '.' . $this->column, '=', $value->value);

		/** @var User|null $user */
		$user = Auth::user();
		$visibility = resolve(ConfigManager::class)->getValueAsEnum('culling_visibility', CullingVisibility::class) ?? CullingVisibility::EDITOR;
		match (CullingReach::of($user, $visibility)) {
			CullingReach::ALL => null,
			CullingReach::NONE => $query->whereRaw('1 = 0'),
			CullingReach::EDITABLE => $query->whereIn(PA::ALBUM_ID, function (BaseBuilder $editable) use ($user): void {
				$editable->select('albums.id')->from('albums');
				resolve(AlbumQueryPolicy::class)->appendEditableCondition($editable, $user);
			}),
		};
	}
}
