<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Services;

use App\Constants\PhotoAlbum as PA;
use App\Enum\CullStatus;
use Illuminate\Contracts\Database\Query\Builder;

/**
 * SQL for queries over an album and its descendants that join their
 * `photo_album` rows (covers): a photo in the album is judged by the album's
 * own row, a photo only in a descendant by the joined descendant row
 * (Feature 129, FR-129-05, ADR-129-01).
 */
final class AlbumRowSql
{
	/**
	 * The value of `$column` (a `photo_album` column) that decides for album `?`.
	 */
	public static function deciding(string $column): string
	{
		return 'COALESCE((SELECT own_row.' . $column . ' FROM ' . PA::PHOTO_ALBUM . ' own_row WHERE own_row.photo_id = photos.id AND own_row.album_id = ?), ' . PA::PHOTO_ALBUM . '.' . $column . ')';
	}

	/**
	 * Leaves out the photos rejected in `$album_id` (Feature 129, FR-129-05).
	 */
	public static function excludeRejected(Builder $query, string $album_id): void
	{
		$query->whereRaw('COALESCE(' . self::deciding('cull_status') . ", '') <> ?", [$album_id, CullStatus::REJECTED->value]);
	}
}
