<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Actions\Photo;

use App\Constants\PhotoAlbum as PA;
use App\Enum\ColourLabel;
use App\Events\PhotoCullingChanged;
use App\Models\Album;
use App\Models\Photo;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Set or clear the colour label of photos in one album (`POST /api/v2/Photo::colourLabel`).
 * Feature 129, FR-129-03.
 */
class SetColourLabel
{
	/**
	 * @param Collection<int,Photo> $photos photos linked into $album
	 */
	public function do(Collection $photos, Album $album, ?ColourLabel $colour_label): void
	{
		$photo_ids = $photos->map(fn (Photo $photo) => $photo->id)->values()->all();

		DB::table(PA::PHOTO_ALBUM)
			->where(PA::ALBUM_ID, '=', $album->id)
			->whereIn(PA::PHOTO_ID, $photo_ids)
			->update(['colour_label' => $colour_label?->value]);

		PhotoCullingChanged::dispatch($photo_ids, $album->id);
	}
}
