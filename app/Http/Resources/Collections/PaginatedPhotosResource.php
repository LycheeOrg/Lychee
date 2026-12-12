<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Http\Resources\Collections;

use App\DTO\PhotoAlbumRow;
use App\Enum\TimelinePhotoGranularity;
use App\Http\Resources\Models\PhotoResource;
use App\Http\Resources\Models\Utils\TimelineData;
use App\Http\Resources\Traits\HasPrepPhotoCollection;
use App\Http\Resources\Traits\HasTimelineData;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript()]
class PaginatedPhotosResource extends Data
{
	use HasPrepPhotoCollection;
	use HasTimelineData;

	/** @var Collection<int,PhotoResource> */
	#[LiteralTypeScriptType('App.Http.Resources.Models.PhotoResource[]')]
	public Collection $photos;

	public int $current_page;
	public int $last_page;
	public int $per_page;
	public int $total;

	/**
	 * @param ?LengthAwarePaginator<int,\App\Models\Photo> $paginated_photos
	 * @param string|null                                  $album_id         the album ID for photo resources
	 * @param TimelinePhotoGranularity|null                $photo_timeline   the timeline granularity setting
	 * @param array<string,PhotoAlbumRow>                  $album_rows       the photos' rows in the album, read by the caller (Feature 129, Q-129-30)
	 * @param bool                                         $shows_culling    the viewer receives the album's culling values (Q-129-29)
	 */
	public function __construct(
		?LengthAwarePaginator $paginated_photos,
		?string $album_id,
		?TimelinePhotoGranularity $photo_timeline = null,
		bool $is_smart_album = false,
		array $album_rows = [],
		bool $shows_culling = false,
	) {
		$photos = collect($paginated_photos?->items() ?? []);
		$this->photos = $this->toPhotoResources(
			photos: $photos,
			album_id: $album_id,
			should_downgrade: $this->resolveDowngradeMap($photos),
			is_smart_album: $is_smart_album,
			album_rows: $album_rows,
			shows_culling: $shows_culling,
		);
		$this->current_page = $paginated_photos?->currentPage() ?? 1;
		$this->last_page = $paginated_photos?->lastPage() ?? 1;
		$this->per_page = $paginated_photos?->perPage() ?? 0;
		$this->total = $paginated_photos?->total() ?? 0;

		$this->prepPhotosCollection();

		if (!$photo_timeline instanceof TimelinePhotoGranularity) {
			return;
		}

		// setup timeline data
		$photo_granularity = $this->getPhotoTimeline($photo_timeline);
		$this->photos = TimelineData::setTimeLineDataForPhotos($this->photos, $photo_granularity);
	}
}
