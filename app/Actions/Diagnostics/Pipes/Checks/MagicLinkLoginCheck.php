<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Diagnostics\Pipes\Checks;

use App\Contracts\DiagnosticPipe;
use App\DTO\DiagnosticData;
use App\Services\Auth\MagicLinkSigner;

/**
 * Warns when `magic_link_enabled` is on but a prerequisite is missing (Feature 130, FR-130-12).
 */
readonly class MagicLinkLoginCheck implements DiagnosticPipe
{
	public const V8_DETAIL = 'v8 is off: set V8_ENABLED=true in .env.';
	public const PRO_DETAIL = 'Magic link login needs Lychee Pro.';
	public const MAIL_DETAIL = 'Mail is not configured: set MAIL_FROM_ADDRESS and the mailer settings (MAIL_DRIVER, MAIL_HOST, …) in .env.';

	private const array DETAILS = [
		MagicLinkSigner::NEEDS_V8 => self::V8_DETAIL,
		MagicLinkSigner::NEEDS_PRO => self::PRO_DETAIL,
		MagicLinkSigner::NEEDS_MAIL => self::MAIL_DETAIL,
	];

	public function __construct(
		private MagicLinkSigner $magic_link,
	) {
	}

	/**
	 * {@inheritDoc}
	 */
	public function handle(array &$data, \Closure $next): array
	{
		$unmet = $this->magic_link->unmetPrerequisites();
		if ($unmet !== []) {
			$data[] = DiagnosticData::warn(
				'Magic link login is enabled but not available.',
				self::class,
				array_map(fn (string $prerequisite): string => self::DETAILS[$prerequisite], $unmet),
			);
		}

		return $next($data);
	}
}
