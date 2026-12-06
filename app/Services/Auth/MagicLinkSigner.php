<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Services\Auth;

use App\DTO\MagicLinkCheck;
use App\DTO\MagicLinkToken;
use App\Enum\MagicLinkRejection;
use App\Models\User;
use App\Services\Traits\DerivesAppKey;

/**
 * Issues and checks magic sign-in link tokens (Feature 130, DO-130-01, ADR-130-01).
 *
 * Stateless: the token ({@see MagicLinkToken}, user id, expiry and MAC as one
 * base64url value) carries its own expiry, and the MAC is an HMAC-SHA256 keyed
 * from `app.key`, as the temporary-link codes are, over a fixed prefix, the
 * user id, the expiry and the account's current email. Nothing is stored, so
 * a token works until it expires (FR-130-10); changing the account's email
 * cancels it.
 */
final class MagicLinkSigner
{
	use DerivesAppKey;

	/** Keeps these MACs apart from any other HMAC keyed by `app.key` (NFR-130-03). */
	private const DOMAIN = 'lychee-magic-link-v1';

	public function __construct(
		private readonly MagicLinkFeature $feature,
	) {
	}

	/**
	 * Whether the account may sign in with a magic link: it has an email and is
	 * not an LDAP account, whose password the directory checks (FR-130-05).
	 */
	public function isEligible(User $user): bool
	{
		return !$user->is_ldap && $user->email !== null && $user->email !== '';
	}

	/**
	 * A token for `$user`, valid for `magic_link_lifetime` minutes from now.
	 */
	public function issue(User $user): string
	{
		$expires_at = now()->timestamp + $this->feature->lifetimeInSeconds();

		return (new MagicLinkToken(
			user_id: $user->id,
			expires_at: $expires_at,
			mac: $this->mac($user->id, $expires_at, (string) $user->email),
		))->toString();
	}

	/**
	 * Checks shape, expiry, account and MAC, in this order.
	 */
	public function check(string $value): MagicLinkCheck
	{
		$token = MagicLinkToken::tryParse($value);
		if ($token === null) {
			return MagicLinkCheck::rejected(MagicLinkRejection::MALFORMED);
		}

		if ($token->expires_at <= now()->timestamp) {
			return MagicLinkCheck::rejected(MagicLinkRejection::EXPIRED);
		}

		$user = User::query()->find($token->user_id);
		if ($user === null) {
			return MagicLinkCheck::rejected(MagicLinkRejection::UNKNOWN_USER);
		}

		if (!$this->isEligible($user)) {
			return MagicLinkCheck::rejected(MagicLinkRejection::INELIGIBLE);
		}

		if (!hash_equals($this->mac($user->id, $token->expires_at, (string) $user->email), $token->mac)) {
			return MagicLinkCheck::rejected(MagicLinkRejection::BAD_MAC);
		}

		return MagicLinkCheck::accepted($user);
	}

	/**
	 * The raw 32-byte MAC.
	 */
	private function mac(int $user_id, int $expires_at, string $email): string
	{
		$payload = self::DOMAIN . '|' . $user_id . '|' . $expires_at . '|' . $email;

		return hash_hmac('sha256', $payload, $this->getAppKey(), true);
	}
}
