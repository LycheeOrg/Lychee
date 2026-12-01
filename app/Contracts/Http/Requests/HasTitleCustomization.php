<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Contracts\Http\Requests;

use App\Enum\AlbumTitleColor;
use App\Enum\AlbumTitlePosition;

interface HasTitleCustomization
{
	/**
	 * @var AlbumTitleColor|null
	 */
	public ?AlbumTitleColor $title_color { get; }

	/**
	 * @var AlbumTitlePosition|null
	 */
	public ?AlbumTitlePosition $title_position { get; }
}
