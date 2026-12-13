<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Enum;

/**
 * Shift type.
 */
enum ShiftType: string
{
	case RELATIVE = 'relative';
	case ABSOLUTE = 'absolute';
}
