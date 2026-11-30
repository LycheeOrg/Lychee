<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Contracts\Http\Requests;

use Illuminate\Support\Carbon;

interface HasUploadDate
{
	/**
	 * @var Carbon|null
	 */
	public ?Carbon $upload_date { get; }
}
