<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

/**
 * We don't care for unhandled exceptions in tests.
 * It is the nature of a test to throw an exception.
 * Without this suppression we had 100+ Linter warning in this file which
 * don't help anything.
 *
 * @noinspection PhpDocMissingThrowsInspection
 * @noinspection PhpUnhandledExceptionInspection
 */

namespace Tests\Feature_v2;

use App\Http\Controllers\XAccelProbeController;
use App\Http\Responses\XAccelRedirect;
use Illuminate\Support\Facades\URL;
use Tests\Feature_v2\Base\BaseApiWithDataTest;

/**
 * Feature 127: the probe file of the X-Accel-Redirect Diagnostics check
 * (FR-127-11, S-127-20).
 */
class XAccelProbeTest extends BaseApiWithDataTest
{
	private function signedProbeUrl(int $seconds = 60): string
	{
		return URL::temporarySignedRoute('x-accel-probe', now()->addSeconds($seconds), [], false);
	}

	public function testFlagOffServesTheProbeFile(): void
	{
		config(['features.x-accel-redirect' => false]);

		$response = $this->get($this->signedProbeUrl());

		$this->assertOk($response);
		$response->assertHeaderMissing('X-Accel-Redirect');
		self::assertSame(file_get_contents(XAccelProbeController::probePath()), $response->streamedContent());
	}

	public function testFlagOnHandsTheProbeFileToTheWebServer(): void
	{
		config(['features.x-accel-redirect' => true]);

		$response = $this->get($this->signedProbeUrl());

		$this->assertOk($response);
		self::assertSame(XAccelRedirect::headerValue(realpath(XAccelProbeController::probePath())), $response->headers->get('X-Accel-Redirect'));
		self::assertSame('', $response->streamedContent());
	}

	public function testMissingSignatureIsForbidden(): void
	{
		$this->assertForbidden($this->get('/x-accel-probe'));
	}

	public function testTamperedSignatureIsForbidden(): void
	{
		$url = preg_replace('/signature=[0-9a-f]+/', 'signature=' . str_repeat('0', 64), $this->signedProbeUrl());

		$this->assertForbidden($this->get($url));
	}

	public function testExpiredSignatureIsForbidden(): void
	{
		$this->assertForbidden($this->get($this->signedProbeUrl(-10)));
	}

	public function testProbeSetsNoCookie(): void
	{
		$response = $this->get($this->signedProbeUrl());

		$this->assertOk($response);
		$response->assertHeaderMissing('Set-Cookie');
	}
}
