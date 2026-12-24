<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Enum;

/**
 * Which stored photos a Content Credentials check takes (Feature 138,
 * FR-138-16, FR-138-18).
 */
enum C2paCheckMode: string
{
	/** Photos never checked. */
	case UNCHECKED = 'unchecked';
	/** Photos whose file could not be checked. */
	case FAILED = 'failed';
	/** Photos checked against another revision of the trust list. */
	case RECHECK = 'recheck';
}
