<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Contracts\Http\Requests;

use App\Enum\AlbumTitleColor;
use App\Enum\AlbumTitlePosition;

interface HasTitleCustomization
{
	public ?AlbumTitleColor $title_color { get; }

	public ?AlbumTitlePosition $title_position { get; }
}
