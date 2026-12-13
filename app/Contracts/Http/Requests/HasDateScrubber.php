<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Contracts\Http\Requests;

interface HasDateScrubber
{
	/**
	 * @var bool|null the per-album date scrubber override; null follows the global setting
	 */
	public ?bool $is_date_scrubber_enabled { get; }

	/**
	 * Whether the request carried the field at all. Omitting it leaves the
	 * stored override unchanged (same contract as `published_at`, Feature
	 * 068), so clients that predate Feature 071 keep working.
	 */
	public bool $is_date_scrubber_enabled_provided { get; }
}
