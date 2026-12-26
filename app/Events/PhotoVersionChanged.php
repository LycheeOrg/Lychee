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
 * Another version of a photo became current: a new version or a restore
 * (Feature 134, FR-134-13).
 *
 * Dispatched next to {@see PhotoSaved}, for the cached listings it does not
 * reach: those that select the photo by a condition rather than by a
 * `photo_album` row (smart and tag albums), which would show the previous
 * image until they expire. Only {@see \App\Listeners\ManagedCachePhotoListingInvalidator}
 * listens. The person albums of the faces deleted with the replaced image
 * are named by {@see PhotoPersonsChanged}.
 *
 * Feature 140 (FR-140-09) dispatches it as well for a photo whose watermark
 * tone changed, and for one whose watermarked copy a watermark job replaced
 * (`WatermarkerJob` lifecycle step 5c), for the same listings.
 */
class PhotoVersionChanged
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
