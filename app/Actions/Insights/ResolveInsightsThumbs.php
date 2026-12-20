<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Insights;

use App\Http\Resources\Insights\TimeSpanData;
use App\Models\Photo;
use App\Policies\AlbumPolicy;
use App\Policies\PhotoQueryPolicy;
use Illuminate\Support\Facades\Auth;

/**
 * Fills the thumbnail URLs of the time-span photos (Feature 085, FR-085-09).
 *
 * Runs on every request, after the cache: URLs may be signed and expire, and
 * with `$visible_only` a photo the viewer can no longer open gets none
 * (Feature 135, FR-135-07).
 */
class ResolveInsightsThumbs
{
	public function __construct(
		private readonly PhotoQueryPolicy $photo_query_policy,
	) {
	}

	public function apply(TimeSpanData $time_span, bool $visible_only = false): void
	{
		$ids = array_values(array_filter([
			$time_span->first?->photo_id,
			$time_span->last?->photo_id,
			$time_span->busiest_day?->photo_id,
		], fn (?string $id): bool => $id !== null));

		if ($ids === []) {
			return;
		}

		$query = Photo::query()->with('size_variants')->whereIn('photos.id', $ids);
		if ($visible_only) {
			$this->photo_query_policy->applyVisibilityFilter($query, Auth::user(), AlbumPolicy::getUnlockedAlbumIDs());
		}

		$urls = $query
			->get()
			->mapWithKeys(fn (Photo $photo): array => [$photo->id => $photo->size_variants->getThumb()?->url])
			->all();

		if ($time_span->first !== null) {
			$time_span->first->thumb_url = $urls[$time_span->first->photo_id] ?? null;
		}
		if ($time_span->last !== null) {
			$time_span->last->thumb_url = $urls[$time_span->last->photo_id] ?? null;
		}
		if ($time_span->busiest_day !== null) {
			$time_span->busiest_day->thumb_url = $urls[$time_span->busiest_day->photo_id] ?? null;
		}
	}
}
