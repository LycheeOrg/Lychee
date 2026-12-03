<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Photo;

use App\Jobs\RecomputePhotoBucketsJob;
use App\Models\Photo;
use App\Services\BucketKeys;
use App\Services\TitleSplitter;

/**
 * Rename a photo (`PATCH /api/v2/Photo::rename`, MCP `rename_photo`).
 */
class Rename
{
	public function do(Photo $photo, string $title): void
	{
		$photo->title = $title;
		$title_split = TitleSplitter::split($photo->title);
		$photo->title_base = $title_split->base;
		$photo->title_index = $title_split->index;
		$photo->title_date_key = BucketKeys::titleDateKey($photo->title);
		$photo->save();

		// title/title_base are bucket-relevant columns - recompute every
		// album this photo is linked into whenever either actually changed.
		RecomputePhotoBucketsJob::dispatchIf($photo->wasChanged(['title', 'title_base']), $photo->id);
	}
}
