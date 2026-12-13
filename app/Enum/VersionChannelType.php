<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Enum;

/**
 * Channel types used by Lychee.
 */
enum VersionChannelType: string
{
	case RELEASE = 'release';
	case GIT = 'git';
	case TAG = 'tag';
}