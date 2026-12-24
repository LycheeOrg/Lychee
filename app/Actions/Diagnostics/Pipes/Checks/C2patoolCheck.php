<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Diagnostics\Pipes\Checks;

use App\Contracts\DiagnosticPipe;
use App\DTO\DiagnosticData;
use App\Metadata\C2pa\C2patool;
use App\Models\User;
use App\Repositories\ConfigManager;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;

/**
 * Tells whether Content Credentials are validated (Feature 138, FR-138-17):
 * a warning when `c2pa_enabled` is on and `c2patool` is missing or does not
 * answer, else the version of the tool.
 *
 * Administrators only: the list of diagnostics errors is public, and it
 * must not describe the tools of this server to anyone else.
 */
readonly class C2patoolCheck implements DiagnosticPipe
{
	public function __construct(
		private ConfigManager $config_manager,
		private C2patool $tool,
	) {
	}

	/**
	 * {@inheritDoc}
	 */
	public function handle(array &$data, \Closure $next): array
	{
		if (!Schema::hasTable('configs')) {
			// @codeCoverageIgnoreStart
			return $next($data);
			// @codeCoverageIgnoreEnd
		}

		/** @var User|null $user */
		$user = Auth::user();
		if ($user?->may_administrate !== true ||
			// Not there yet while the migrations of an upgrade are pending.
			!$this->config_manager->hasKey('c2pa_enabled') ||
			!$this->config_manager->getValueAsBool('c2pa_enabled')
		) {
			return $next($data);
		}

		$data[] = $this->line();

		return $next($data);
	}

	private function line(): DiagnosticData
	{
		if (!$this->config_manager->hasC2patool()) {
			return DiagnosticData::warn(
				'c2patool was not found: Content Credentials are not validated.',
				self::class,
				[
					'Install c2patool (' . config('c2pa.c2patool_releases_url') . ') or give its path in `c2patool_path`, then set `has_c2patool` back to 2; or turn `c2pa_enabled` off.',
					'The Docker images of LycheeOrg ship it.',
				],
			);
		}

		$version = $this->tool->version();
		if ($version === null) {
			return DiagnosticData::warn(
				'c2patool did not tell its version: Content Credentials may not be validated.',
				self::class,
				['Check `c2patool_path`, or set `has_c2patool` back to 2 to look for the tool again.'],
			);
		}

		return DiagnosticData::info(sprintf('Content Credentials are validated with c2patool %s.', $version), self::class);
	}
}
