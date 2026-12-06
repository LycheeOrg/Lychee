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
 * directly), leaves out the rejected rows when the instance setting hides
 * rejects (one setting for every album, Q-129-22) and the viewer is not a
 * curator of the row's album.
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
		private readonly VerifyInterface $verify_interface,
	) {
	}

	public function apply(Builder $query, ?User $user): void
	{
		if (!$this->verify_interface->is_pro() || $user?->may_administrate === true) {
			return;
		}

		$setting = $this->config_manager->getValueAsEnum('rejected_photos_visibility', RejectedPhotosVisibility::class) ?? RejectedPhotosVisibility::SHOWN;
		if ($setting === RejectedPhotosVisibility::SHOWN) {
			return;
		}

		// Keep the row unless it is rejected in an album this viewer does not curate.
		$query->where(fn ($q) => $q
			->where(PA::CULL_STATUS, '<>', CullStatus::REJECTED->value)
			->orWhereIn(PA::ALBUM_ID, function (QueryBuilder $curated) use ($user): void {
				$curated->select('albums.id')->from('albums');
				$this->album_query_policy->appendCullingCuratorCondition($curated, $user, AlbumPolicy::getUnlockedAlbumIDs());
			})
		);
	}
}
