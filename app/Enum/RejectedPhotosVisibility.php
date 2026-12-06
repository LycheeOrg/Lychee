<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Enum;

/**
 * Who rejected photos are hidden from in an album (Feature 129, FR-129-18,
 * ADR-129-03). Instance config `rejected_photos_visibility`, overridden by
 * `albums.rejected_photos_visibility` (null = instance value).
 */
enum RejectedPhotosVisibility: string
{
	case SHOWN = 'shown';
	case HIDDEN_FROM_VISITORS = 'hidden_from_visitors';
	case HIDDEN_FROM_EVERYONE = 'hidden_from_everyone';

	/**
	 * Whether the server leaves rejects out for visitors (non-curators).
	 */
	public function hidesFromVisitors(): bool
	{
		return $this !== self::SHOWN;
	}
}
