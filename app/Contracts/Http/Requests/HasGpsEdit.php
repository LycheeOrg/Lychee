<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Contracts\Http\Requests;

use App\DTO\GpsEdit;

interface HasGpsEdit
{
	/**
	 * Feature 131: null when the request leaves the position untouched.
	 */
	public ?GpsEdit $gps_edit { get; }
}
