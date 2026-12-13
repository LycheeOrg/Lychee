<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Actions\Insights\Helpers;

use App\Actions\Insights\PhotoRow;

/**
 * A dated item with its capture time read in the timezone it was taken in.
 */
final readonly class DatedItem
{
	public function __construct(
		public PhotoRow $row,
		public LocalMoment $moment,
	) {
	}

	/**
	 * Whether this item was captured before the other one.
	 */
	public function isEarlierThan(self $other): bool
	{
		return $this->row->taken_at < $other->row->taken_at;
	}
}
