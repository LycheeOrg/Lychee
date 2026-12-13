<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Enum;

/**
 * Enum FrameTimeFormat.
 *
 * Hour cycle of the time shown in the Frame clock box (Feature 088).
 */
enum FrameTimeFormat: string
{
	case H24 = '24h';
	case H12 = '12h';
}
