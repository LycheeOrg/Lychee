<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Enum;

use App\Models\User;

/**
 * What a {@see VisibilityLevel} gives one viewer, among the albums they may
 * access (Feature 129, FR-129-08): all of them, none, or the ones they may
 * edit. The access itself is the caller's.
 */
enum VisibilityReach
{
	case ALL;
	case NONE;
	case EDITABLE;

	public static function of(?User $user, VisibilityLevel $visibility): self
	{
		if ($user?->may_administrate === true) {
			return self::ALL;
		}

		return match ($visibility) {
			VisibilityLevel::ANONYMOUS => self::ALL,
			VisibilityLevel::AUTHENTICATED => $user === null ? self::NONE : self::ALL,
			VisibilityLevel::EDITOR => $user === null ? self::NONE : self::EDITABLE,
		};
	}
}
