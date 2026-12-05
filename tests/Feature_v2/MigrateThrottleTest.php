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

use Illuminate\Support\Facades\Cache;
use Tests\Feature_v2\Base\BaseApiWithDataTest;

class MigrateThrottleTest extends BaseApiWithDataTest
{
	public function testMigrateIsThrottled(): void
	{
		Cache::flush();
		for ($i = 0; $i < 10; $i++) {
			// Migration is already complete in the test environment: we are redirected home.
			$this->get('/migrate')->assertStatus(307);
		}

		$this->get('/migrate')->assertStatus(429);
	}

	public function testMigrateThrottleDoesNotConsumeOtherRouteBudgets(): void
	{
		Cache::flush();
		for ($i = 0; $i < 10; $i++) {
			$this->get('/migrate');
		}

		// Album::unlock is also throttled at 10 per minute: it must keep its own counter.
		$response = $this->postJson('Album::unlock', ['album_id' => $this->album1->id, 'password' => 'wrong']);
		$this->assertForbidden($response);
	}
}
