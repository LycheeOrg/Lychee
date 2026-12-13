<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Enum;

/**
 * Who may see a Lightroom edit (`lightroom_visibility`) or export it as a
 * preset (`lightroom_preset_export`) (Feature 132, FR-132-07, FR-132-08).
 *
 * `NONE` only makes sense for the export: it stops everyone, admins
 * included (D4).
 *
 * v8 mirrors {@see LightroomAccess::allows()} for each photo of a smart
 * album (`lightroomLevelAllows()` in `v8/utils/lightroomEdit.ts`, Q-132-18 A).
 */
enum LightroomAccess: string
{
	case GUEST = 'guest';
	case AUTHENTICATED = 'authenticated';
	case OWNER = 'owner';
	case ADMIN = 'admin';
	case NONE = 'none';

	/**
	 * Whether a user passes this level.
	 *
	 * Admins pass every level but `NONE`.
	 *
	 * @param bool $is_logged_in the user is logged in
	 * @param bool $is_owner     the user owns the album (or, in an album without owner, the photo)
	 * @param bool $is_admin     the user may administrate
	 */
	public function allows(bool $is_logged_in, bool $is_owner, bool $is_admin): bool
	{
		return match ($this) {
			self::GUEST => true,
			self::AUTHENTICATED => $is_logged_in,
			self::OWNER => $is_owner || $is_admin,
			self::ADMIN => $is_admin,
			self::NONE => false,
		};
	}
}
