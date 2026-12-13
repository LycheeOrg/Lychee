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
 * Fired when one or more photos are moved from one album to another.
 * Dispatched from MoveOrDuplicate action when source and destination albums differ.
 */
class PhotoMoved
{
	use Dispatchable;
	use SerializesModels;

	/**
	 * Create a new event instance.
	 *
	 * @param array<int,string> $photo_ids batched so listeners can resolve affected albums once per call instead of once per photo
	 */
	public function __construct(
		public array $photo_ids,
		public string $from_album_id,
		public string $to_album_id,
	) {
	}
}
