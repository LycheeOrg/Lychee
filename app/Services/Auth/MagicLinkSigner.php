<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Services\Auth;

use App\DTO\MagicLinkToken;
use App\Enum\MagicLinkRejection;
use App\Exceptions\MagicLinkRejectedException;
use App\Models\User;
use App\Repositories\ConfigManager;
use App\Services\MailConfiguration;
use App\Services\Traits\DerivesAppKey;
use LycheeVerify\Contract\VerifyInterface;

/**
 * Magic link login (Feature 130, DO-130-01, ADR-130-01): whether it is active,
 * who may use it, and its tokens.
 *
 * Active when `magic_link_enabled` is on and every prerequisite holds: v8,
 * Lychee Pro, a mail configuration (FR-130-01). The request endpoint, the
 * middleware, `InitConfig` and Diagnostics all ask this class.
 *
 * Tokens are stateless: the token ({@see MagicLinkToken}, user id, expiry and
 * MAC as one base64url value) carries its own expiry, and the MAC is an
 * HMAC-SHA256 keyed from `app.key`, as the temporary-link codes are, over a
 * fixed prefix, the user id, the expiry and the account's current email.
 * Nothing is stored, so a token works until it expires (FR-130-10); changing
 * the account's email cancels it.
 *
 * Resolve it once the request middleware have run: it reads the settings and
 * the licence on each call.
 */
final class MagicLinkSigner
{
	use DerivesAppKey;

	public const string NEEDS_V8 = 'v8';
	public const string NEEDS_PRO = 'pro';
	public const string NEEDS_MAIL = 'mail';

	/** Keeps these MACs apart from any other HMAC keyed by `app.key` (NFR-130-03). */
	private const string DOMAIN = 'lychee-magic-link-v1';

	public function __construct(
		private readonly ConfigManager $configs,
		private readonly VerifyInterface $verify,
		private readonly MailConfiguration $mail_configuration,
	) {
	}

	public function isActive(): bool
	{
		return $this->isEnabled() && $this->unmetPrerequisites() === [];
	}

	/**
	 * Whether the admin turned the setting on, whatever the prerequisites.
	 * Off while the setting does not exist yet (migration pending), so
	 * `lychee:diagnostics` still reaches its migration check (FR-130-12).
	 */
	public function isEnabled(): bool
	{
		return $this->configs->hasKey('magic_link_enabled') && $this->configs->getValueAsBool('magic_link_enabled');
	}

	/**
	 * The prerequisites that do not hold, empty when the setting is off.
	 *
	 * @return list<self::NEEDS_*>
	 */
	public function unmetPrerequisites(): array
	{
		if (!$this->isEnabled()) {
			return [];
		}

		return array_keys(array_filter([
			self::NEEDS_V8 => config('features.v8') !== true,
			self::NEEDS_PRO => !$this->verify->is_pro(),
			self::NEEDS_MAIL => !$this->mail_configuration->isConfigured(),
		]));
	}

	public function lifetimeInSeconds(): int
	{
		return $this->configs->getValueAsInt('magic_link_lifetime') * 60;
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
		$expires_at = now()->timestamp + $this->lifetimeInSeconds();

		return new MagicLinkToken(
			user_id: $user->id,
			expires_at: $expires_at,
			mac: $this->mac($user->id, $expires_at, (string) $user->email),
		)->toString();
	}

	/**
	 * The account `$value` signs in, after checking shape, expiry, account and MAC, in this order.
	 *
	 * @throws MagicLinkRejectedException with the first check that fails
	 */
	public function check(string $value): User
	{
		$token = MagicLinkToken::tryParse($value);
		if ($token === null) {
			throw new MagicLinkRejectedException(MagicLinkRejection::MALFORMED);
		}

		if ($token->expires_at <= now()->timestamp) {
			throw new MagicLinkRejectedException(MagicLinkRejection::EXPIRED);
		}

		$user = User::query()->find($token->user_id);
		if ($user === null) {
			throw new MagicLinkRejectedException(MagicLinkRejection::UNKNOWN_USER);
		}

		if (!$this->isEligible($user)) {
			throw new MagicLinkRejectedException(MagicLinkRejection::INELIGIBLE);
		}

		if (!hash_equals($this->mac($user->id, $token->expires_at, (string) $user->email), $token->mac)) {
			throw new MagicLinkRejectedException(MagicLinkRejection::BAD_MAC);
		}

		return $user;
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
