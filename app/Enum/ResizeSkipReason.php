<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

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
	// An order item references the original: its buyer keeps the full size (Q-126-13 A).
	case SOLD = 'sold';
	// The shop offers the photo, on itself or on one of its albums: what can be bought stays full size (Q-126-15 A).
	case PURCHASABLE = 'purchasable';
	// Another writer held the photo's file lock too long; the next batch tries again (FR-126-15).
	case BUSY = 'busy';
	// A writer that bypassed the lock changed the original or the checksum before the commit; the next batch tries again (Q-126-16 A).
	case CHANGED = 'changed';

	// The feature was turned off since the job was dispatched.
	case DISABLED = 'disabled';
}
