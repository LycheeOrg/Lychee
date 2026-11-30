<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Photo\StructOfArrays;

use App\Http\Resources\Models\Utils\PreformattedPhotoData;
use App\Http\Resources\V3\AlbumExifStatisticsResource;
use App\Http\Resources\V3\ExifCountsResource;
use App\Models\Album;
use App\Models\User;
use App\Repositories\ConfigManager;
use App\Services\Image\FileExtensionService;

/**
 * EXIF counts of an album's direct photos for the album statistics drawer
 * (Feature 122, FR-122-01 … FR-122-05, ADR-122-01).
 *
 * The photos are those the v3 listing returns for the album
 * ({@see ResolvesPhotoSource::resolvePhotoQuery()}), images only. Each field
 * is one `GROUP BY` query on the stored value (NFR-122-01); the values are
 * then formatted as {@see PreformattedPhotoData} formats them, and values
 * formatting alike are merged.
 */
class QueryPhotoExifCounts
{
	use ResolvesPhotoSource;

	public function __construct(
		private readonly ConfigManager $config_manager,
	) {
	}

	public function do(Album $album, ?User $user): AlbumExifStatisticsResource
	{
		if (!$this->config_manager->getValueAsBool('display_exif_data')) {
			$none = new ExifCountsResource([], []);

			return new AlbumExifStatisticsResource($none, $none, $none, $none, $none);
		}

		$as_stored = fn (string $value): string => $value;

		return new AlbumExifStatisticsResource(
			lens: $this->countField($album, $user, 'lens', $as_stored),
			shutter: $this->countField($album, $user, 'shutter', PreformattedPhotoData::formatShutter(...)),
			aperture: $this->countField($album, $user, 'aperture', PreformattedPhotoData::formatAperture(...)),
			iso: $this->countField($album, $user, 'iso', PreformattedPhotoData::formatIso(...)),
			model: $this->countField($album, $user, 'model', $as_stored),
		);
	}

	/**
	 * @param 'lens'|'shutter'|'aperture'|'iso'|'model' $column
	 * @param \Closure(string): string                  $format
	 */
	private function countField(Album $album, ?User $user, string $column, \Closure $format): ExifCountsResource
	{
		$rows = $this->resolvePhotoQuery($album, $user)
			->toBase()
			->whereIn('photos.mime_type', FileExtensionService::SUPPORTED_IMAGE_MIME_TYPES)
			->whereNotNull('photos.' . $column)
			->where('photos.' . $column, '<>', '')
			->select('photos.' . $column . ' as value')
			->selectRaw('COUNT(*) as photo_count')
			->groupBy('photos.' . $column)
			->get();

		$counts = [];
		foreach ($rows as $row) {
			$key = $format(strval($row->value));
			$counts[$key] = ($counts[$key] ?? 0) + intval($row->photo_count);
		}

		return ExifCountsResource::fromCounts($counts);
	}
}
