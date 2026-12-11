<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Http\Controllers\Gallery;

use App\Contracts\Models\AbstractAlbum;
use App\Enum\TimelinePhotoGranularity;
use App\Http\Requests\Album\GetAlbumPhotosRequest;
use App\Http\Resources\Collections\PaginatedPhotosResource;
use App\Models\Album;
use App\Models\Extensions\SortingDecorator;
use App\Models\PersonAlbum;
use App\Models\Photo;
use App\Models\TagAlbum;
use App\Policies\AlbumPolicy;
use App\Repositories\ConfigManager;
use App\Repositories\PhotoRepository;
use App\Services\AlbumRowValues;
use App\SmartAlbums\BaseSmartAlbum;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;

/**
 * Controller for returning paginated photos.
 * Used by the pagination feature - frontend loads album metadata via /Album::head,
 * then fetches paginated photos via this endpoint.
 */
class AlbumPhotosController extends Controller
{
	public function __construct(
		private readonly PhotoRepository $photo_repository,
		private readonly ConfigManager $config_manager,
		private readonly AlbumRowValues $album_row_values,
	) {
	}

	/**
	 * Get paginated photos.
	 *
	 * @param GetAlbumPhotosRequest $request the request with validated album_id and page
	 *
	 * @return PaginatedPhotosResource paginated list of photos with metadata
	 */
	public function get(GetAlbumPhotosRequest $request): PaginatedPhotosResource
	{
		/** @var Album|TagAlbum|PersonAlbum|BaseSmartAlbum $album */
		$album = $request->album;

		$per_page = $request->configs()->getValueAsInt('photos_per_page');

		if ($album instanceof BaseSmartAlbum) {
			return new PaginatedPhotosResource(
				paginated_photos: $album->getPhotos(),
				album_id: $album->id,
				photo_timeline: $this->config_manager->getValueAsEnum('timeline_photos_granularity', TimelinePhotoGranularity::class),
				is_smart_album: true,
			);
		}

		$sorting = $album->getEffectivePhotoSorting();

		// grants_full_photo_access
		if ($album instanceof TagAlbum || $album instanceof PersonAlbum) {
			// @phpstan-ignore method.notFound
			$query = $album->photos()->with(['size_variants', 'tags', 'palette', 'statistics', 'rating']);

			// Apply sorting via SortingDecorator
			/** @var SortingDecorator<Photo> */
			$sorting_decorator = new SortingDecorator($query);

			$paginated_photos = $sorting_decorator
				->orderPhotosBy($sorting->column, $sorting->order)
				->paginate($per_page);

			return new PaginatedPhotosResource(
				paginated_photos: $paginated_photos,
				album_id: $album->id,
				photo_timeline: $album->photo_timeline,
			);
		}

		/** @var Album $album */
		$tag_ids = $request->tag_ids;
		$tag_logic = $request->tag_logic;

		$paginator = $this->photo_repository->getPhotosForAlbumPaginated(
			$album->id,
			$sorting,
			$per_page,
			count($tag_ids) > 0 ? $tag_ids : null,
			$tag_logic,
			$request->person_id,
		);

		return new PaginatedPhotosResource(
			paginated_photos: $paginator,
			album_id: $album->id,
			photo_timeline: $album->photo_timeline,
			// Feature 129, Q-129-30: one query for the page's rows in this album.
			album_rows: $this->album_row_values->of(array_map(fn (Photo $photo) => $photo->id, $paginator->items()), $album->id),
			shows_culling: Gate::check(AlbumPolicy::CAN_SEE_CULLING, [AbstractAlbum::class, $album]),
		);
	}
}
