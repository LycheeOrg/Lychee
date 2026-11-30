<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Insights\Helpers;

/**
 * The first and last item captured with one device. The earlier capture
 * wins a tie for first; the later item wins a tie for last.
 */
final readonly class DeviceSpan
{
	public function __construct(
		public DatedItem $first,
		public DatedItem $last,
	) {
	}

	public static function of(DatedItem $item): self
	{
		return new self($item, $item);
	}

	/**
	 * The span once the item is taken into account.
	 */
	public function with(DatedItem $item): self
	{
		return new self(
			first: $item->isEarlierThan($this->first) ? $item : $this->first,
			last: $item->isEarlierThan($this->last) ? $this->last : $item,
		);
	}
}
