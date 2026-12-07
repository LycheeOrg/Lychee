<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Enum;

/**
 * Who receives the cull statuses and colour labels of an album, config
 * `culling_visibility` (Feature 129, FR-129-08, Q-129-32 B): anyone who may
 * access the album, logged-in users who may access it, or users who may edit
 * it. Admins always receive them.
 */
enum CullingVisibility: string
{
	case ANONYMOUS = 'anonymous';
	case AUTHENTICATED = 'authenticated';
	case EDITOR = 'editor';
}
