<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Enum;

/**
 * Why an original is left at its size by the auto-resize of Feature 126.
 */
enum ResizeSkipReason: string
{
	// Not a resizable medium (Q-126-05 A).
	case VIDEO = 'video';
	case RAW = 'raw';
	case GIF = 'gif';
	// Animated PNG or WebP, told by the file header (Q-126-05 A: still images only).
	case ANIMATED = 'animated';
	case PANORAMA_360 = 'is_360';
	case UNSUPPORTED_FORMAT = 'unsupported_format';

	// State of the photo or its file.
	case NO_ORIGINAL = 'no_original';
	case SYMLINK = 'symlink';
	case WITHIN_LIMITS = 'within_limits';

	// The feature was turned off since the job was dispatched.
	case DISABLED = 'disabled';
}
