<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Enum;

/**
 * The audience of an album-level value (Feature 129, FR-129-08): anyone who
 * may access the album, logged-in users who may access it, or users who may
 * edit it. Admins always belong to it. Configs `culling_visibility` (who
 * receives cull statuses and colour labels, Q-129-32 B) and
 * `highlight_visibility` (who sees highlights, display only, Q-129-36 A).
 */
enum VisibilityLevel: string
{
	case ANONYMOUS = 'anonymous';
	case AUTHENTICATED = 'authenticated';
	case EDITOR = 'editor';
}
