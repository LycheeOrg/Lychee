<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Enum;

use App\Models\User;

/**
 * The albums whose culling values a viewer receives, among those they may
 * access (Feature 129, FR-129-08, Q-129-32): all of them, none, or the ones
 * they may edit. The access itself is the caller's.
 */
enum CullingReach
{
	case ALL;
	case NONE;
	case EDITABLE;

	public static function of(?User $user, CullingVisibility $visibility): self
	{
		if ($user?->may_administrate === true) {
			return self::ALL;
		}

		return match ($visibility) {
			CullingVisibility::ANONYMOUS => self::ALL,
			CullingVisibility::AUTHENTICATED => $user === null ? self::NONE : self::ALL,
			CullingVisibility::EDITOR => $user === null ? self::NONE : self::EDITABLE,
		};
	}
}
