<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Enum;

/**
 * Why the XMP backfill could not read a photo's file
 * (`photo_lightroom_edits.failure`, Feature 131, Q-131-11 A).
 */
enum XmpReadFailure: string
{
	/** No RAW or ORIGINAL size variant, or its file is gone. */
	case MISSING_FILE = 'missing_file';
	/** The file is there but could not be read. */
	case UNREADABLE = 'unreadable';
}
