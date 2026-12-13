<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Actions\Photo;

use App\Constants\PhotoAlbum as PA;
use App\Enum\CullStatus;
use App\Events\PhotoCullingChanged;
use App\Jobs\RecomputeAlbumStatsJob;
use App\Models\Album;
use App\Models\Photo;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Set or clear the cull status of photos in one album (`POST /api/v2/Photo::cull`).
 * Feature 129, FR-129-02, FR-129-05.
 */
class SetCullStatus
{
	/**
	 * @param Collection<int,Photo> $photos photos linked into $album
	 */
	public function do(Collection $photos, Album $album, CullStatus $cull_status): void
	{
		$photo_ids = $photos->map(fn (Photo $photo) => $photo->id)->values()->all();
		$rows = DB::table(PA::PHOTO_ALBUM)->where(PA::ALBUM_ID, '=', $album->id)->whereIn(PA::PHOTO_ID, $photo_ids);

		// The automatic cover skips rejects: any change to or from `rejected`
		// recomputes the album (and its ancestors).
		$touches_rejected = $cull_status === CullStatus::REJECTED || (clone $rows)->where(PA::CULL_STATUS, '=', CullStatus::REJECTED->value)->exists();

		$rows->update(['cull_status' => $cull_status->value]);

		PhotoCullingChanged::dispatch($photo_ids, $album->id);
		RecomputeAlbumStatsJob::dispatchIf($touches_rejected, $album->id);
	}
}
