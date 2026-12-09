<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Photo;

use App\Constants\PhotoAlbum as PA;
use App\Events\PhotoHighlightToggled;
use App\Models\Album;
use App\Models\Photo;
use App\Services\BucketKeyWriter;
use App\Services\PhotoHighlightSync;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Highlight photos in one album or remove the highlight (`POST /api/v2/Photo::highlight`,
 * MCP `set_photo_highlighted`). Feature 129, FR-129-01, FR-129-06, ADR-129-01.
 */
class SetHighlighted
{
	public function __construct(
		private readonly BucketKeyWriter $bucket_key_writer,
		private readonly PhotoHighlightSync $highlight_sync,
	) {
	}

	/**
	 * @param Collection<int,Photo> $photos photos linked into $album
	 */
	public function do(Collection $photos, Album $album, bool $is_highlighted): void
	{
		$photo_ids = $photos->map(fn (Photo $photo) => $photo->id)->values()->all();

		DB::table(PA::PHOTO_ALBUM)
			->where(PA::ALBUM_ID, '=', $album->id)
			->whereIn(PA::PHOTO_ID, $photo_ids)
			->update(['is_highlighted' => $is_highlighted]);

		// The highlight is bucket-relevant: rewrite the keys of these rows of
		// this album only, never the photos' rows in other albums.
		$this->bucket_key_writer->writePhotoAlbumKeys(fn (Builder $q) => $q
			->where('album_id', '=', $album->id)
			->whereIn('photo_id', $photo_ids));

		$this->highlight_sync->recompute($photo_ids);

		PhotoHighlightToggled::dispatch($photo_ids, $album->id);
	}
}
