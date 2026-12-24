<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Diagnostics\Pipes\Infos;

use App\Actions\Diagnostics\Diagnostics;
use App\Contracts\DiagnosticStringPipe;
use App\Facades\Helpers;
use App\Repositories\ConfigManager;

/**
 * Info on what image processing we have available.
 */
readonly class ExtensionsInfo implements DiagnosticStringPipe
{
	public function __construct(
		private ConfigManager $config_manager,
	) {
	}

	/**
	 * {@inheritDoc}
	 */
	public function handle(array &$data, \Closure $next): array
	{
		// About Imagick version
		$imagick = extension_loaded('imagick');
		if ($imagick) {
			/** @disregard P1009 */
			$imagick_version = \Imagick::getVersion();
		} else {
			$imagick = '-';
		}
		if (!isset($imagick_version, $imagick_version['versionNumber'])) {
			$imagick_version = '-';
		} else {
			$imagick_version = $imagick_version['versionNumber'];
		}

		// About GD version
		if (function_exists('gd_info')) {
			$gd_version = gd_info();
		} else {
			$gd_version = ['GD Version' => '-'];
		}

		$data[] = Diagnostics::line('exec() Available:', Helpers::isExecAvailable() ? 'yes' : 'no');
		$data[] = Diagnostics::line('Imagick Available:', (string) $imagick);
		$data[] = Diagnostics::line('Imagick Enabled:', $this->config_manager->getValueAsBool('imagick') ? 'yes' : 'no');
		$data[] = Diagnostics::line('Imagick Version:', (string) $imagick_version);
		$data[] = Diagnostics::line('GD Version:', $gd_version['GD Version']);

		return $next($data);
	}
}
