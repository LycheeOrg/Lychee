<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\DTO;

use App\Enum\MagicLinkRejection;
use App\Models\User;

/**
 * Outcome of checking a magic sign-in link (Feature 130, DO-130-03):
 * the account to sign in, or why the link was refused.
 */
final class MagicLinkCheck
{
	private function __construct(
		public readonly ?User $user,
		public readonly ?MagicLinkRejection $rejection,
	) {
	}

	public static function accepted(User $user): self
	{
		return new self($user, null);
	}

	public static function rejected(MagicLinkRejection $rejection): self
	{
		return new self(null, $rejection);
	}
}
