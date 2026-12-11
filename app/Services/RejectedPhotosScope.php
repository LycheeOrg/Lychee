<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Services;

use App\Constants\PhotoAlbum as PA;
use App\Enum\CullStatus;
use App\Enum\RejectedPhotosVisibility;
use App\Enum\VisibilityLevel;
use App\Models\User;
use App\Policies\AlbumQueryPolicy;
use App\Repositories\ConfigManager;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * "Photos of album X as this viewer sees them" (Feature 129, FR-129-18,
 * ADR-129-03): on a query over `photo_album` rows (joined or queried
 * directly), leaves out the rejected rows the instance setting hides from
 * this viewer (one setting for every album, Q-129-22). The setting reads as
 * the level of who sees rejects (Q-129-39):
 *  - `shown`: `anonymous`, everyone;
 *  - `hidden_from_visitors`: `authenticated`, not guests (Q-129-33);
 *  - `hidden_from_everyone`: `culling_visibility`, whoever receives the
 *    row's album culling values (Q-129-32), since the browser can only hide
 *    a reject it can identify.
 * Admins see every reject. While `culling_enabled` is off nothing is hidden:
 * the setting reads as `shown` (FR-129-21, Q-129-41).
 *
 * Each row is judged by its own album, so a view over an album and its
 * descendants judges every photo by the album it is reached through.
 * Hiding does not depend on the edition (FR-129-15, Q-129-28).
 */
class RejectedPhotosScope
{
	private readonly VisibilityLevel $sees_rejects;

	public function __construct(
		private readonly AlbumQueryPolicy $album_query_policy,
		ConfigManager $config_manager,
	) {
		$hiding = $config_manager->getValueAsBool('culling_enabled')
			? ($config_manager->getValueAsEnum('rejected_photos_visibility', RejectedPhotosVisibility::class) ?? RejectedPhotosVisibility::SHOWN)
			: RejectedPhotosVisibility::SHOWN;
		$this->sees_rejects = match ($hiding) {
			RejectedPhotosVisibility::SHOWN => VisibilityLevel::ANONYMOUS,
			RejectedPhotosVisibility::HIDDEN_FROM_VISITORS => VisibilityLevel::AUTHENTICATED,
			RejectedPhotosVisibility::HIDDEN_FROM_EVERYONE => $config_manager->getValueAsEnum('culling_visibility', VisibilityLevel::class) ?? VisibilityLevel::EDITOR,
		};
	}

	/**
	 * Every condition reads `photo_album` columns, so it goes on the base
	 * query whether the caller holds an Eloquent or a query builder.
	 *
	 * @param EloquentBuilder<covariant \Illuminate\Database\Eloquent\Model>|QueryBuilder $query
	 */
	public function apply(EloquentBuilder|QueryBuilder $query, ?User $user): void
	{
		// Before the match: `appendEditableCondition()` adds nothing for admins,
		// and Laravel drops an empty group, which would leave `cull_status <> -1`.
		if ($user?->may_administrate === true) {
			return;
		}

		$base = $query instanceof EloquentBuilder ? $query->getQuery() : $query;
		match ($this->sees_rejects) {
			VisibilityLevel::ANONYMOUS => null,
			VisibilityLevel::AUTHENTICATED => !$user instanceof User ? $base->where(PA::CULL_STATUS, '<>', CullStatus::REJECTED->value) : null,
			// Keep the row unless it is rejected in an album this viewer may not edit (guests: `1 = 0`).
			VisibilityLevel::EDITOR => $base->where(fn (QueryBuilder $q) => $q
				->where(PA::CULL_STATUS, '<>', CullStatus::REJECTED->value)
				->orWhere(fn (QueryBuilder $editable) => $this->album_query_policy->appendEditableCondition($editable, $user, PA::ALBUM_ID))
			),
		};
	}
}
