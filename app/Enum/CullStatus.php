<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Enum;

/**
 * Cull status of a photo within one album (`photo_album.cull_status`,
 * Feature 129, FR-129-02): an integer, never NULL, so "not rejected" is
 * `cull_status <> -1` (Q-129-23).
 */
enum CullStatus: int
{
	case REJECTED = -1;
	case UNFLAGGED = 0;
	case PICKED = 1;

	/**
	 * The value of a `cull:` search token (FR-129-17): `picked` or `rejected`.
	 */
	public static function fromToken(string $token): ?self
	{
		return match (strtolower($token)) {
			'picked' => self::PICKED,
			'rejected' => self::REJECTED,
			default => null,
		};
	}
}
