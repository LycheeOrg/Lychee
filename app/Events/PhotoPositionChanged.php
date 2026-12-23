<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * `PATCH /Photo` changed a photo's latitude, longitude or altitude
 * (Feature 131, FR-131-06, Q-131-14).
 *
 * Dispatched next to {@see PhotoSaved}, for the cached listings it does not
 * reach: those that select the photo by a condition rather than by a
 * `photo_album` row (smart, tag and person albums, Timeline details requested
 * by photo id). Only {@see \App\Listeners\ManagedCachePhotoListingInvalidator}
 * listens, so a removed position is not served from them until they expire.
 */
class PhotoPositionChanged
{
	use Dispatchable;
	use SerializesModels;

	/**
	 * @param array<int,string> $photo_ids
	 */
	public function __construct(
		public array $photo_ids,
	) {
	}
}
