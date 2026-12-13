<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Enum;

/**
 * Why a photo is in `original_resize_skips`: its original could not be
 * resized and the Maintenance batches leave it out (Feature 126, DO-126-02).
 */
enum OriginalResizeSkipReason: string
{
	case SYMLINK = 'symlink';
	case ANIMATED = 'animated';
	case FAILED = 'failed';
}
