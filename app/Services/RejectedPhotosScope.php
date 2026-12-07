<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Services;

use App\Constants\PhotoAlbum as PA;
use App\Enum\CullingReach;
use App\Enum\CullingVisibility;
use App\Enum\CullStatus;
use App\Enum\RejectedPhotosVisibility;
use App\Models\User;
use App\Policies\AlbumQueryPolicy;
use App\Repositories\ConfigManager;
use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * "Photos of album X as this viewer sees them" (Feature 129, FR-129-18,
 * ADR-129-03): on a query over `photo_album` rows (joined or queried
 * directly), leaves out the rejected rows the instance setting hides from
 * this viewer (one setting for every album, Q-129-22):
 *  - `hidden_from_visitors`: from guests (Q-129-33);
 *  - `hidden_from_everyone`: from whoever does not receive the row's album
 *    culling values (`culling_visibility`, Q-129-32), since the browser can
 *    only hide a reject it can identify.
 *
 * Each row is judged by its own album, so a view over an album and its
 * descendants judges every photo by the album it is reached through.
 * Hiding does not depend on the edition (FR-129-15, Q-129-28).
 */
class RejectedPhotosScope
{
	private readonly RejectedPhotosVisibility $setting;
	private readonly CullingVisibility $culling_visibility;

	public function __construct(
		private readonly AlbumQueryPolicy $album_query_policy,
		ConfigManager $config_manager,
	) {
		$this->setting = $config_manager->getValueAsEnum('rejected_photos_visibility', RejectedPhotosVisibility::class) ?? RejectedPhotosVisibility::SHOWN;
		$this->culling_visibility = $config_manager->getValueAsEnum('culling_visibility', CullingVisibility::class) ?? CullingVisibility::EDITOR;
	}

	public function apply(Builder $query, ?User $user): void
	{
		match ($this->rejectsKeptIn($user)) {
			CullingReach::ALL => null,
			CullingReach::NONE => $query->where(PA::CULL_STATUS, '<>', CullStatus::REJECTED->value),
			// Keep the row unless it is rejected in an album this viewer may not edit.
			CullingReach::EDITABLE => $query->where(fn ($q) => $q
				->where(PA::CULL_STATUS, '<>', CullStatus::REJECTED->value)
				->orWhereIn(PA::ALBUM_ID, function (QueryBuilder $editable) use ($user): void {
					$editable->select('albums.id')->from('albums');
					$this->album_query_policy->appendEditableCondition($editable, $user);
				})
			),
		};
	}

	/**
	 * The albums whose rejects this viewer receives.
	 */
	private function rejectsKeptIn(?User $user): CullingReach
	{
		return match ($this->setting) {
			RejectedPhotosVisibility::SHOWN => CullingReach::ALL,
			RejectedPhotosVisibility::HIDDEN_FROM_VISITORS => $user === null ? CullingReach::NONE : CullingReach::ALL,
			RejectedPhotosVisibility::HIDDEN_FROM_EVERYONE => CullingReach::of($user, $this->culling_visibility),
		};
	}
}
