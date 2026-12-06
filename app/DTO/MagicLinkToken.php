<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\DTO;

use function Safe\preg_match;

/**
 * Magic sign-in link token (Feature 130, DO-130-02, ADR-130-01).
 *
 * Written `{user_id}.{expires_at}.{mac}`: the account id, the expiry in Unix
 * seconds and the base64url HMAC-SHA256 without padding (43 characters).
 * Parsing only checks the shape; {@see \App\Services\Auth\MagicLinkSigner}
 * checks the MAC.
 */
final class MagicLinkToken
{
	private const PATTERN = '/^([1-9][0-9]{0,9})\.([0-9]{1,12})\.([A-Za-z0-9_-]{43})$/D';

	public function __construct(
		public readonly int $user_id,
		public readonly int $expires_at,
		public readonly string $mac,
	) {
	}

	/**
	 * The token, or `null` when the value does not have the token's shape.
	 */
	public static function tryParse(string $value): ?self
	{
		if (preg_match(self::PATTERN, $value, $matches) !== 1) {
			return null;
		}

		return new self(user_id: (int) $matches[1], expires_at: (int) $matches[2], mac: $matches[3]);
	}

	public function toString(): string
	{
		return $this->user_id . '.' . $this->expires_at . '.' . $this->mac;
	}
}
