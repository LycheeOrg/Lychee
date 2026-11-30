<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Diagnostics\Pipes\Checks;

use App\Contracts\DiagnosticPipe;
use App\DTO\DiagnosticData;
use Safe\Exceptions\InfoException;
use function Safe\ini_get;

/**
 * We want to make sure that our users are using OPcache for faster php code execution.
 */
class OpCacheCheck implements DiagnosticPipe
{
	/**
	 * {@inheritDoc}
	 */
	public function handle(array &$data, \Closure $next): array
	{
		if (!$this->isOpcacheGetConfigurationAvailable()) {
			// @codeCoverageIgnoreStart
			$data[] = DiagnosticData::warn('opcache_get_configuration() is not available.', self::class, ['We are unable to check for performance optimizations.']);

			return $next($data);
			// @codeCoverageIgnoreEnd
		}

		if (!self::isEnabled(opcache_get_configuration())) {
			// @codeCoverageIgnoreStart
			$data[] = DiagnosticData::warn('OPcache is not enabled.', self::class, ['Enabling it will improve performance.']);
			// @codeCoverageIgnoreEnd
		}

		return $next($data);
	}

	/**
	 * Whether a configuration returned by `opcache_get_configuration()` has OPcache enabled.
	 * The directive is reported as a bool.
	 *
	 * @param array<string,mixed>|false $opcache_conf
	 */
	public static function isEnabled(array|false $opcache_conf): bool
	{
		return is_array($opcache_conf) && ($opcache_conf['directives']['opcache.enable'] ?? false) === true;
	}

	/**
	 * Check if the `opcache_get_configuration` function is available.
	 */
	private function isOpcacheGetConfigurationAvailable(): bool
	{
		try {
			$disabled_functions = explode(',', ini_get('disable_functions'));

			return function_exists('opcache_get_configuration') && !in_array('opcache_get_configuration', $disabled_functions, true);
			// @codeCoverageIgnoreStart
		} catch (InfoException $e) {
			return false;
		}
		// @codeCoverageIgnoreEnd
	}
}
