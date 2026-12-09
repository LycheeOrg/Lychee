<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Diagnostics\Pipes\Infos;

use App\Actions\Diagnostics\Diagnostics;
use App\Contracts\DiagnosticStringPipe;
use Illuminate\Support\Facades\Log;

/**
 * Which version of Lychee are we using?
 *
 * @codeCoverageIgnore We no not check this file as it is only directed to docker.
 */
class DockerVersionInfo implements DiagnosticStringPipe
{
	/**
	 * {@inheritDoc}
	 */
	public function handle(array &$data, \Closure $next): array
	{
		$docker = 'false';
		if ($this->isDocker()) {
			$docker = match (true) {
				$this->isLinuxServer() => 'linuxserver.io',
				$this->isLycheeOrg() => 'lycheeorg',
				$this->isLycheeFrankenPHP() => 'lycheeorg-frankenphp',
				default => 'custom',
			};
		}

		$data[] = Diagnostics::line('Docker:', $docker);

		return $next($data);
	}

	/**
	 * Check if we are running in Docker.
	 */
	public function isDocker(): bool
	{
		try {
			return is_file('/.dockerenv');
		} catch (\Exception $e) {
			// Silent catch.
			Log::warning($e);

			return false;
		}
	}

	/**
	 * Check if we are running a LinuxServer.io Docker image.
	 */
	public function isLinuxServer(): bool
	{
		return is_file('/build_version');
	}

	/**
	 * Check if we are running one of the LycheeOrg images, whose worker runs
	 * in its own container (docker/scripts/entrypoint.sh).
	 */
	public function isLycheeOrgImage(): bool
	{
		return $this->isLycheeOrg() || $this->isLycheeFrankenPHP();
	}

	/**
	 * Check if we are running a LycheeOrg Lychee-Docker image.
	 */
	public function isLycheeOrg(): bool
	{
		return is_file(base_path('/docker_target'));
	}

	/**
	 * Check if we are running a LycheeOrg Lychee image (frankenphp).
	 */
	public function isLycheeFrankenPHP(): bool
	{
		return is_file(base_path('/frankenphp_target'));
	}
}
