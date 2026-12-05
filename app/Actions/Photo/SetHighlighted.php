<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Photo;

use App\Events\PhotoHighlightToggled;
use App\Jobs\RecomputePhotoBucketsJob;
use App\Models\Photo;
use Illuminate\Support\Collection;

/**
 * Highlight photos or remove the highlight (`POST /api/v2/Photo::highlight`, MCP `set_photo_highlighted`).
 */
class SetHighlighted
{
	/**
	 * @param Collection<int,Photo> $photos
	 */
	public function do(Collection $photos, bool $is_highlighted): void
	{
		foreach ($photos as $photo) {
			$photo->is_highlighted = $is_highlighted;
			$photo->save();

			// is_highlighted is a bucket-relevant column - recompute every
			// album this photo is linked into whenever it actually changed.
			RecomputePhotoBucketsJob::dispatchIf($photo->wasChanged('is_highlighted'), $photo->id);
		}
		$photo_ids = $photos->map(fn (Photo $photo) => $photo->id)->all();

		PhotoHighlightToggled::dispatch($photo_ids);
	}
}
