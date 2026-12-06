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
use App\Models\User;
use App\Policies\AlbumPolicy;
use App\Policies\AlbumQueryPolicy;
use App\Repositories\ConfigManager;
use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use LycheeVerify\Contract\VerifyInterface;

/**
 * "Photos of album X as this viewer sees them" (Feature 129, FR-129-18,
 * ADR-129-03): on a query over `photo_album` rows (joined or queried
 * directly), leaves out the rows rejected in an album that hides rejects
 * from this viewer: the album's own setting (or the instance default) hides
 * them and the viewer is not a curator of that album.
 *
 * Each row is judged by its own album, so a view over an album and its
 * descendants judges every photo by the album it is reached through.
 * Without Pro nothing is hidden (FR-129-15).
 */
class RejectedPhotosScope
{
	public function __construct(
		private readonly AlbumQueryPolicy $album_query_policy,
		private readonly ConfigManager $config_manager,
	) {
	}

	public function apply(Builder $query, ?User $user): void
	{
		if (!app(VerifyInterface::class)->is_pro() || $user?->may_administrate === true) {
			return;
		}

		$instance_hides = ($this->config_manager->getValueAsEnum('rejected_photos_visibility', RejectedPhotosVisibility::class) ?? RejectedPhotosVisibility::SHOWN)->hidesFromVisitors();
		$hiding_values = [RejectedPhotosVisibility::HIDDEN_FROM_VISITORS->value, RejectedPhotosVisibility::HIDDEN_FROM_EVERYONE->value];

		$query->whereNot(fn ($q) => $q
			->whereRaw('COALESCE(' . PA::CULL_STATUS . ", '') = ?", [CullStatus::REJECTED->value])
			->whereIn(PA::ALBUM_ID, fn (QueryBuilder $hiding) => $hiding
				->select('hiding_albums.id')
				->from('albums', 'hiding_albums')
				->where(fn (QueryBuilder $h) => $h
					->whereIn('hiding_albums.rejected_photos_visibility', $hiding_values)
					->when($instance_hides, fn (QueryBuilder $h2) => $h2->orWhereNull('hiding_albums.rejected_photos_visibility'))))
			->whereNotIn(PA::ALBUM_ID, function (QueryBuilder $curated) use ($user): void {
				$curated->select('albums.id')->from('albums');
				$this->album_query_policy->appendCullingCuratorCondition($curated, $user, AlbumPolicy::getUnlockedAlbumIDs());
			})
		);
	}
}
