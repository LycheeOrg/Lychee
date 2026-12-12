<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Contracts\Http\Requests;

use App\Models\PersonAlbum;

interface HasPersonAlbum extends HasBaseAlbum
{
	public ?PersonAlbum $album { get; }
}
