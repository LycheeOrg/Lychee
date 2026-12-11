<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Enum;

enum MetricsAccess: string
{
	case PUBLIC = 'public';
	case LOGGED_IN = 'logged-in users';
	case OWNER = 'owner';
	case ADMIN = 'admin';
}
