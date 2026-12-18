<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Diagnostics\Pipes\Checks;

use App\Contracts\DiagnosticPipe;
use App\DTO\DiagnosticData;
use App\Models\User;
use App\Repositories\ConfigManager;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Schema;
use function Safe\preg_match;
use Symfony\Component\Process\Exception\ExceptionInterface as ProcessException;

/**
 * Warns when the exiftool used by Lychee is affected by CVE-2026-151084
 * (GHSA-5w7m-q5vw-rhm2): ExifTool 13.20 to 13.67 runs Perl code from the
 * JSON metadata of a crafted file when it copies its tags. Fixed in 13.68.
 *
 * Administrators only: the list of diagnostics errors is public, and it must
 * not tell anyone else that this server can be attacked.
 *
 * The version comes from `exiftool -ver`: a distribution package that
 * backported the fix still reports its old version.
 */
readonly class ExiftoolVersionCheck implements DiagnosticPipe
{
	public const FIRST_AFFECTED = '13.20';
	public const FIRST_FIXED = '13.68';
	public const ADVISORY = 'https://github.com/advisories/GHSA-5w7m-q5vw-rhm2';

	public function __construct(
		private ConfigManager $config_manager,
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
		if ($user?->may_administrate !== true || !$this->config_manager->hasExiftool()) {
			return $next($data);
		}

		$version = $this->version();
		if ($version !== null && self::isAffected($version)) {
			$data[] = DiagnosticData::warn(
				sprintf('exiftool %s is affected by CVE-2026-151084 (code execution from crafted image metadata): update exiftool to %s or later.', $version, self::FIRST_FIXED),
				self::class,
				[
					sprintf('Affected: ExifTool %s to 13.67. Lychee avoids the known attack path, but only an update fixes it. See %s', self::FIRST_AFFECTED, self::ADVISORY),
					'A distribution package that backported the fix still reports its old version: in that case, ignore this warning.',
				],
			);
		}

		return $next($data);
	}

	public static function isAffected(string $version): bool
	{
		return version_compare($version, self::FIRST_AFFECTED, '>=') && version_compare($version, self::FIRST_FIXED, '<');
	}

	/**
	 * The version printed by `exiftool -ver`, or null when exiftool cannot
	 * run or prints something else.
	 */
	private function version(): ?string
	{
		// Empty `exiftool_path` means "resolve via $PATH", as in Metadata\Writer.
		$path = $this->config_manager->getValueAsString('exiftool_path');

		try {
			$result = Process::timeout(10)->run([$path !== '' ? $path : 'exiftool', '-ver']);
		} catch (ProcessException) {
			return null;
		}

		$output = trim($result->output());

		return $result->successful() && preg_match('/^\d+\.\d+$/', $output) === 1 ? $output : null;
	}
}
