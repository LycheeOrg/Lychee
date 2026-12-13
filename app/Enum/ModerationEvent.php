<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Enum;

/**
 * Moderation history event: a photo was hidden (held) or made visible (approved).
 */
enum ModerationEvent: string
{
	case HELD = 'held';
	case APPROVED = 'approved';
}
