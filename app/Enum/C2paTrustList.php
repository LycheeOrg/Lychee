<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Enum;

/**
 * The trust list the signer of a trusted manifest chains to
 * (`photo_c2pa.trust_list`, Feature 138, D8).
 */
enum C2paTrustList: string
{
	/** The official C2PA trust list. */
	case OFFICIAL = 'official';
	/** The interim trust list, frozen on 2026-01-01. */
	case LEGACY = 'legacy';
}
