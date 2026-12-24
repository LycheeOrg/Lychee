<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Enum;

/**
 * What the validation of a file's C2PA manifest ("Content Credentials")
 * found (`photo_c2pa.state`, Feature 138, DO-138-02).
 */
enum C2paState: string
{
	/** The file carries no manifest. */
	case NONE = 'none';
	/** The file only refers to a manifest stored elsewhere; Lychee does not fetch it (D1). */
	case REMOTE = 'remote';
	/** The manifest is malformed, its signature fails, or it does not match the bytes of the file. */
	case INVALID = 'invalid';
	/** The manifest is intact, but its signer is on no trust list. */
	case VALID = 'valid';
	/** The manifest is intact and its signer chains to a trust list. */
	case TRUSTED = 'trusted';

	/**
	 * Whether the file carries a manifest Lychee read (`has_c2pa`, FR-138-12).
	 */
	public function hasManifest(): bool
	{
		return match ($this) {
			self::INVALID, self::VALID, self::TRUSTED => true,
			self::NONE, self::REMOTE => false,
		};
	}

	/**
	 * The states of files that carry a manifest Lychee read.
	 *
	 * @return list<string>
	 */
	public static function withManifest(): array
	{
		return [self::INVALID->value, self::VALID->value, self::TRUSTED->value];
	}
}
