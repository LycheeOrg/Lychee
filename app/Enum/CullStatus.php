<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Enum;

/**
 * Cull status of a photo within one album (`photo_album.cull_status`).
 *
 * `NULL` in the column means unflagged (Feature 129, FR-129-02).
 */
enum CullStatus: string
{
	case PICKED = 'picked';
	case REJECTED = 'rejected';
}
