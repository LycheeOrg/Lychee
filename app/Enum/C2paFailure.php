<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Enum;

/**
 * Why the Content Credentials of a photo's file could not be validated
 * (`photo_c2pa.failure`, Feature 138, D4).
 */
enum C2paFailure: string
{
	/** No RAW or ORIGINAL size variant, or its file is gone. */
	case MISSING_FILE = 'missing_file';
	/** The file is there but the validator could not read it, or answered something unexpected. */
	case UNREADABLE = 'unreadable';
	/** The validator does not know this file type. */
	case UNSUPPORTED = 'unsupported';
	/** The validator ran past its time limit (D6). */
	case TIMEOUT = 'timeout';
}
