<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Enum;

/**
 * Why a magic sign-in link was refused (Feature 130, DO-130-03).
 *
 * Only written to the `login` log channel: the visitor always gets the same answer.
 */
enum MagicLinkRejection: string
{
	/** The feature is not active (FR-130-01). */
	case INACTIVE = 'inactive';
	/** Too many tokens from this IP. */
	case THROTTLED = 'throttled';
	/** Not 64 base64url characters, or a user id below 1 or a negative expiry. */
	case MALFORMED = 'malformed';
	case EXPIRED = 'expired';
	case UNKNOWN_USER = 'unknown_user';
	/** LDAP account or no email (FR-130-05). */
	case INELIGIBLE = 'ineligible';
	/** The MAC does not match: forged, altered, or the account's email changed. */
	case BAD_MAC = 'bad_mac';
}
