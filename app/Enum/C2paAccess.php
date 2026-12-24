<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Enum;

/**
 * Who may see the Content Credentials of a photo (`c2pa_visibility`,
 * Feature 138, FR-138-09).
 *
 * v8 mirrors {@see C2paAccess::allows()} for each photo of an album without
 * an owner (`c2paLevelAllows()` in `v8/utils/c2pa.ts`).
 */
enum C2paAccess: string
{
	case GUEST = 'guest';
	case AUTHENTICATED = 'authenticated';
	case OWNER = 'owner';
	case ADMIN = 'admin';

	/**
	 * Whether a user passes this level. Admins pass every level.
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
		};
	}
}
