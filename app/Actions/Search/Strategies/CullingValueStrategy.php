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
use App\Enum\ColourLabel;
use App\Enum\CullStatus;
use App\Enum\VisibilityLevel;
use App\Models\Photo;
use App\Models\User;
use App\Policies\AlbumQueryPolicy;
use App\Repositories\ConfigManager;
use Illuminate\Database\Eloquent\Builder;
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
readonly class CullingValueStrategy implements PhotoSearchTokenStrategy
{
	/**
	 * @param string                                          $column `cull_status` or `colour_label`
	 * @param \Closure(string): (CullStatus|ColourLabel|null) $parse  the token value, or null when it is not accepted
	 */
	public function __construct(
		private string $column,
		private \Closure $parse,
	) {
	}

	/**
	 * @param Builder<Photo> $query
	 */
	public function apply(Builder $query, SearchToken $token): void
	{
		$value = ($this->parse)(strtolower($token->value));
		if ($value === null) {
			throw ValidationException::withMessages(['term' => "Unknown value '{$token->value}' for {$token->modifier?->value}:."]);
		}

		$query->where(PA::PHOTO_ALBUM . '.' . $this->column, '=', $value->value);

		// FR-129-21: while culling is off nobody receives the values, so the token matches nothing.
		$config_manager = resolve(ConfigManager::class);
		if (!$config_manager->getValueAsBool('culling_enabled')) {
			$query->whereRaw('1 = 0');

			return;
		}

		/** @var User|null $user */
		$user = Auth::user();
		$visibility = $config_manager->getValueAsEnum('culling_visibility', VisibilityLevel::class) ?? VisibilityLevel::EDITOR;
		match ($visibility) {
			VisibilityLevel::ANONYMOUS => null,
			VisibilityLevel::AUTHENTICATED => $user === null ? $query->whereRaw('1 = 0') : null,
			// `appendEditableCondition()`: no condition for admins, `1 = 0` for guests.
			VisibilityLevel::EDITOR => resolve(AlbumQueryPolicy::class)->appendEditableCondition($query->getQuery(), $user, PA::ALBUM_ID),
		};
	}
}
