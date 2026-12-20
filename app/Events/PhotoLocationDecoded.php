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
 * {@see \App\Jobs\GeodecodeLocationJob} wrote a place name into `photos.location`
 * (Feature 131, FR-131-05, Q-131-10).
 *
 * Deliberately narrower than {@see PhotoSaved}: only the caches that hold the
 * place name listen (photo listings with their details, search), so a decoded
 * upload never queues album stats/size recomputes or flushes album listings.
 */
class PhotoLocationDecoded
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
