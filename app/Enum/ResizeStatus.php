<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Enum;

/**
 * Result of one auto-resize of an original (Feature 126).
 */
enum ResizeStatus: string
{
	case RESIZED = 'resized';
	case SKIPPED = 'skipped';
	case FAILED = 'failed';
}
