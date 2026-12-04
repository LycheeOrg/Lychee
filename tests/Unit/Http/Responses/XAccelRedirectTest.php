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

namespace Tests\Unit\Http\Responses;

use App\Http\Responses\XAccelRedirect;
use Illuminate\Support\Facades\Config;
use Tests\AbstractTestCase;

/**
 * Feature 127: the `X-Accel-Redirect` value and the feature flag
 * (FR-127-01, FR-127-02, ADR-127-01).
 */
class XAccelRedirectTest extends AbstractTestCase
{
	public function testHeaderValuePrefixesTheAbsolutePath(): void
	{
		self::assertSame(
			'/_lychee_files/app/public/uploads/original/ab/cd/0123abcd.jpg',
			XAccelRedirect::headerValue('/app/public/uploads/original/ab/cd/0123abcd.jpg')
		);
	}

	public function testHeaderValueEncodesEachSegmentAndKeepsTheSlashes(): void
	{
		self::assertSame(
			'/_lychee_files/srv/my%20photos/%C3%BCn%C3%AF/q%3Fx%23y%25z.jpg',
			XAccelRedirect::headerValue('/srv/my photos/ünï/q?x#y%z.jpg')
		);
	}

	public function testFlagOn(): void
	{
		Config::set('features.x-accel-redirect', true);

		self::assertTrue(XAccelRedirect::isEnabled());
	}

	public function testFlagOff(): void
	{
		Config::set('features.x-accel-redirect', false);

		self::assertFalse(XAccelRedirect::isEnabled());
	}

	public function testFlagUnsetIsOff(): void
	{
		Config::set('features.x-accel-redirect', null);

		self::assertFalse(XAccelRedirect::isEnabled());
	}
}
