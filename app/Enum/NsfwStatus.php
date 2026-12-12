<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Enum;

enum NsfwStatus: string
{
	case PENDING = 'pending';
	case FAILED = 'failed';
	case REVIEW = 'review';
	case VISIBLE = 'visible';
}
