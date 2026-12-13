<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Responses\OffloadedFileResponse;
use Illuminate\Routing\Controller;

/**
 * Serves the fixed probe file of the X-Accel-Redirect Diagnostics check
 * (Feature 127, FR-127-11): through the web server when
 * `features.x-accel-redirect` is on, from PHP otherwise. Reached only with a
 * short-lived signed relative URL, see
 * {@see \App\Actions\Diagnostics\Pipes\Checks\XAccelRedirectCheck}.
 */
class XAccelProbeController extends Controller
{
	public static function probePath(): string
	{
		return resource_path('x-accel-probe.txt');
	}

	public function __invoke(): OffloadedFileResponse
	{
		return new OffloadedFileResponse(self::probePath());
	}
}
