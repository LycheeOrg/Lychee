<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Http\Controllers;

use App\Actions\Statistics\Counts;
use App\Actions\Statistics\Spaces;
use App\DTO\AlbumPhotoCount;
use App\DTO\AlbumSpace;
use App\Enum\CountType;
use App\Http\Requests\Statistics\CountsRequest;
use App\Http\Requests\Statistics\SpacePerAlbumRequest;
use App\Http\Requests\Statistics\SpaceSizeVariantRequest;
use App\Http\Resources\Statistics\Album;
use App\Http\Resources\Statistics\CountsData;
use App\Http\Resources\Statistics\Sizes;
use Illuminate\Routing\Controller;
use Illuminate\Support\Collection;

class StatisticsController extends Controller
{
	/**
	 * Fetch the used space per SizeVariant type.
	 *
	 * @return Collection<int,Sizes>
	 */
	public function getSpacePerSizeVariantType(SpaceSizeVariantRequest $request, Spaces $spaces): Collection
	{
		$album_id = $request->album()?->get_id();
		$owner_id = $album_id === null ? $request->ownerId() : null;

		$space_data = $album_id === null
			? $spaces->getSpacePerSizeVariantTypePerUser(owner_id: $owner_id)
			: $spaces->getSpacePerSizeVariantTypePerAlbum(album_id: $album_id);

		return Sizes::collect($space_data);
	}

	/**
	 * Fetch the used space and number of photos per Album (without descendants).
	 *
	 * @return Collection<int,Album>
	 */
	public function getSpacePerAlbum(SpacePerAlbumRequest $request, Spaces $spaces): Collection
	{
		$album_id = $request->album()?->get_id();
		$owner_id = $album_id === null ? $request->ownerId() : null;
		$space_data = $spaces->getSpacePerAlbum(
			album_id: $album_id,
			owner_id: $owner_id
		);
		$count_data = $spaces->getPhotoCountPerAlbum(
			album_id: $album_id,
			owner_id: $owner_id);

		return self::albums($space_data, $count_data);
	}

	/**
	 * Fetch the used space and number of photos per Album with descendants
	 * ! Slow query.
	 *
	 * @return Collection<int,Album>
	 */
	public function getTotalSpacePerAlbum(SpacePerAlbumRequest $request, Spaces $spaces): Collection
	{
		$album_id = $request->album()?->get_id();
		$owner_id = $album_id === null ? $request->ownerId() : null;
		$space_data = $spaces->getTotalSpacePerAlbum(
			album_id: $album_id,
			owner_id: $owner_id
		);
		$count_data = $spaces->getTotalPhotoCountPerAlbum(
			album_id: $album_id,
			owner_id: $owner_id);

		return self::albums($space_data, $count_data);
	}

	/**
	 * One entry per album of the counts, with the size of the same album id.
	 * An album missing from the sizes reports 0 bytes.
	 *
	 * @param Collection<int,AlbumSpace>      $space_data
	 * @param Collection<int,AlbumPhotoCount> $count_data
	 *
	 * @return Collection<int,Album>
	 */
	private static function albums(Collection $space_data, Collection $count_data): Collection
	{
		$sizes = $space_data->keyBy(fn (AlbumSpace $space) => $space->id);

		return $count_data->map(fn (AlbumPhotoCount $count) => new Album($count, $sizes->get($count->id)?->size ?? 0));
	}

	/**
	 * Fetch the number of uploads/taken_at over time (v7 Statistics page).
	 *
	 * @param Counts $counts Dependency injection
	 */
	public function getPhotoCountOverTime(CountsRequest $request, Counts $counts): CountsData
	{
		if ($request->type === CountType::TAKEN_AT) {
			$data = $counts->getTakenAtCountOverTime(
				$request->ownerId(),
				min_date: $request->min,
				max_date: $request->max,
			);
		} else {
			$data = $counts->getCreatedAtCountOverTime(
				$request->ownerId(),
				min_date: $request->min,
				max_date: $request->max,
			);
		}

		$min_taken_at = $counts->getMinTakenAt($request->ownerId());
		$min_created_at = $counts->getMinCreatedAt($request->ownerId());

		return new CountsData($data, $min_taken_at, $min_created_at);
	}
}
