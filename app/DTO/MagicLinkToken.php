<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\DTO;

use ParagonIE\ConstantTime\Base64UrlSafe;
use function Safe\preg_match;
use function Safe\unpack;

/**
 * Magic sign-in link token (Feature 130, DO-130-02, ADR-130-01).
 *
 * 48 bytes written as one base64url value without padding (64 characters):
 * the account id and the expiry in Unix seconds as unsigned 64-bit
 * big-endian integers, then the raw 32-byte HMAC-SHA256. 48 bytes leave no
 * spare bits, so each token has a single spelling. This is encoding, not
 * encryption: parsing only checks the shape, and
 * {@see \App\Services\Auth\MagicLinkSigner} checks the MAC.
 */
final class MagicLinkToken
{
	private const string ENCODED_PATTERN = '/^[A-Za-z0-9_-]{64}$/D';
	private const int INTEGER_BYTES = 8;

	/**
	 * @param int    $user_id    the account to sign in
	 * @param int    $expires_at Unix seconds
	 * @param string $mac        raw 32-byte HMAC-SHA256
	 */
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
		if (preg_match(self::ENCODED_PATTERN, $value) !== 1) {
			return null;
		}

		$bytes = Base64UrlSafe::decodeNoPadding($value);
		$integers = unpack('Juser_id/Jexpires_at', substr($bytes, 0, 2 * self::INTEGER_BYTES));
		if ($integers['user_id'] < 1 || $integers['expires_at'] < 0) {
			return null;
		}

		return new self(user_id: $integers['user_id'], expires_at: $integers['expires_at'], mac: substr($bytes, 2 * self::INTEGER_BYTES));
	}

	public function toString(): string
	{
		return Base64UrlSafe::encodeUnpadded(pack('J', $this->user_id) . pack('J', $this->expires_at) . $this->mac);
	}
}
