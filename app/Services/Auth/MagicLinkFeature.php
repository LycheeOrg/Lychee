<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Services\Auth;

use App\Repositories\ConfigManager;
use App\Services\MailConfiguration;
use LycheeVerify\Contract\VerifyInterface;

/**
 * Whether magic link login is active (Feature 130, FR-130-01, ADR-130-01).
 *
 * Active when `magic_link_enabled` is on and every prerequisite holds: v8,
 * Lychee Pro, a mail configuration. The request endpoint, the middleware,
 * `InitConfig` and Diagnostics all ask this class.
 *
 * Resolve it once the request middleware have run: it reads the settings and
 * the licence on each call.
 */
final class MagicLinkFeature
{
	public const NEEDS_V8 = 'v8';
	public const NEEDS_PRO = 'pro';
	public const NEEDS_MAIL = 'mail';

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
	 */
	public function isEnabled(): bool
	{
		return $this->configs->getValueAsBool('magic_link_enabled');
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
}
