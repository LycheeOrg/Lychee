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
 * Cull statuses or colour labels of photos changed in one album
 * (Feature 129, FR-129-02, FR-129-03, NFR-129-04).
 */
class PhotoCullingChanged
{
	use Dispatchable;
	use SerializesModels;

	/**
	 * @param array<int,string> $photo_ids
	 * @param string            $album_id  the album whose rows changed
	 */
	public function __construct(
		public array $photo_ids,
		public string $album_id,
	) {
	}
}
