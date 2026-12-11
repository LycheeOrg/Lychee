<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Diagnostics\Pipes\Checks;

use App\Actions\Diagnostics\Pipes\Infos\DockerVersionInfo;
use App\Contracts\DiagnosticPipe;
use App\DTO\DiagnosticData;
use App\Http\Controllers\XAccelProbeController;
use App\Http\Responses\XAccelRedirect;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;
use function Safe\file_get_contents;

/**
 * With `features.x-accel-redirect` on, ask the web server for the probe file
 * and check that it sends the bytes itself (Feature 127, FR-127-10,
 * ADR-127-01): a web server that does not handle `X-Accel-Redirect` sends
 * every protected file empty.
 *
 * Runs for admins and from the console only: the errors endpoint is public,
 * and the probe takes a second worker.
 */
class XAccelRedirectCheck implements DiagnosticPipe
{
	/** Both LycheeOrg images listen there (Q-127-05). */
	public const LOOPBACK_URL = 'http://127.0.0.1:8000';

	private const int TIMEOUT_SECONDS = 5;
	private const int PROBE_LIFETIME_SECONDS = 60;
	private const string FIX = 'Map the internal location ' . XAccelRedirect::PREFIX . '/ to the filesystem root in the web server, or set X_ACCEL_REDIRECT_ENABLED=false.';

	/**
	 * {@inheritDoc}
	 */
	public function handle(array &$data, \Closure $next): array
	{
		if (!XAccelRedirect::isEnabled() || !$this->mayRun()) {
			return $next($data);
		}

		$base_url = $this->baseUrl();
		$probe_url = $base_url . URL::temporarySignedRoute('x-accel-probe', now()->addSeconds(self::PROBE_LIFETIME_SECONDS), [], false);

		try {
			$response = Http::timeout(self::TIMEOUT_SECONDS)->get($probe_url);
		} catch (ConnectionException $e) {
			$data[] = DiagnosticData::warn(
				'X-Accel-Redirect: could not verify that the web server sends offloaded files: ' . $e->getMessage(),
				self::class,
				['The check requests ' . $base_url . '/x-accel-probe (http://127.0.0.1:8000 in the LycheeOrg images, APP_URL elsewhere).']
			);

			return $next($data);
		}

		array_push($data, ...$this->diagnose($response));

		return $next($data);
	}

	/**
	 * @return DiagnosticData[] empty when the web server sent the probe file
	 */
	private function diagnose(Response $response): array
	{
		return match (true) {
			$response->header('X-Accel-Redirect') !== '' => [DiagnosticData::error(
				'X-Accel-Redirect: the web server does not handle X-Accel-Redirect, offloaded files are sent empty.',
				self::class,
				[self::FIX]
			)],
			$response->status() !== 200 || $response->body() !== file_get_contents(XAccelProbeController::probePath()) => [DiagnosticData::error(
				'X-Accel-Redirect: the web server did not send the probe file (HTTP ' . $response->status() . ').',
				self::class,
				[self::FIX]
			)],
			default => [],
		};
	}

	private function mayRun(): bool
	{
		return $this->isConsole() || Auth::user()?->may_administrate === true;
	}

	private function baseUrl(): string
	{
		return $this->isLycheeOrgImage() ? self::LOOPBACK_URL : rtrim((string) config('app.url'), '/');
	}

	protected function isLycheeOrgImage(): bool
	{
		return new DockerVersionInfo()->isLycheeOrgImage();
	}

	protected function isConsole(): bool
	{
		return app()->runningInConsole();
	}
}
