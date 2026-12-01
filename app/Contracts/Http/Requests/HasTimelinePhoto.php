<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Contracts\Http\Requests;

use App\Enum\TimelinePhotoGranularity;

interface HasTimelinePhoto
{
	/**
	 * @var TimelinePhotoGranularity|null
	 */
	public ?TimelinePhotoGranularity $photo_timeline { get; }
}
