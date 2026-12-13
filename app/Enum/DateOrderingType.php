<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Enum;

/**
 * Enum DateOrderingType.
 *
 * Determine which date to present first in a min max situation.
 */
enum DateOrderingType: string
{
	case OLDER_YOUNGER = 'older_younger';
	case YOUNGER_OLDER = 'younger_older';
}
