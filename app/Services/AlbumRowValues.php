<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Services;

use App\Constants\PhotoAlbum as PA;
use App\Constants\QueryLimits;
use App\DTO\PhotoAlbumRow;
use App\Enum\SmartAlbumType;
use Illuminate\Support\Facades\DB;

/**
 * Reads the `photo_album` rows of photos in one album (Feature 129): what
 * `PhotoResource` producers pass in (API-129-10, Q-129-30) and what linking
 * carries to new rows, whoever links, never over an existing row
 * (FR-129-10, Q-129-35).
 */
class AlbumRowValues
{
	/**
	 * The photos' rows in the album, one query per chunk; none without an
	 * album or for a smart album, which has no rows.
	 *
	 * @param string[] $photo_ids
	 *
	 * @return array<string,PhotoAlbumRow> keyed by photo id
	 */
	public function of(array $photo_ids, ?string $album_id): array
	{
		if ($album_id === null || SmartAlbumType::tryFrom($album_id) !== null) {
			return [];
		}

		$rows = [];
		foreach (array_chunk(array_values(array_unique($photo_ids)), QueryLimits::ID_CHUNK_SIZE) as $chunk) {
			DB::table(PA::PHOTO_ALBUM)
				->select([PA::PHOTO_ID, PA::IS_HIGHLIGHTED, PA::CULL_STATUS, PA::COLOUR_LABEL])
				->where(PA::ALBUM_ID, '=', $album_id)
				->whereIn(PA::PHOTO_ID, $chunk)
				->get()
				->each(function (object $row) use (&$rows): void {
					$rows[$row->photo_id] = PhotoAlbumRow::fromDb($row);
				});
		}

		return $rows;
	}
}
