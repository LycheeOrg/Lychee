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

namespace Tests\Unit\Jobs\Middleware;

use App\Exceptions\ExternalComponentFailedException;
use App\Jobs\Middleware\WaitForRateLimit;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Sleep;
use Tests\AbstractTestCase;

/**
 * A rate-limited job waits for its slot instead of being released: a release
 * counts as an attempt on a worker and silently drops the job on the sync queue.
 */
class WaitForRateLimitTest extends AbstractTestCase
{
	private const LIMITER = 'wait-for-rate-limit-test';

	protected function setUp(): void
	{
		parent::setUp();
		Carbon::setTestNow(Carbon::create(2026, 12, 3, 12, 0, 0));
		RateLimiter::for(self::LIMITER, fn () => Limit::perSecond(1));
	}

	public function testRunsTheJobAtOnceWhenASlotIsFree(): void
	{
		Sleep::fake();
		$job = $this->makeJob();

		$result = (new WaitForRateLimit(self::LIMITER))->handle($job, fn () => 'ran');

		$this->assertSame('ran', $result);
		$this->assertFalse($job->released);
		Sleep::assertNeverSlept();
	}

	public function testWaitsForTheNextSlotInsteadOfReleasingTheJob(): void
	{
		Sleep::fake(syncWithCarbon: true);
		$middleware = new WaitForRateLimit(self::LIMITER);
		$middleware->handle($this->makeJob(), fn () => 'ran');
		$job = $this->makeJob();

		$result = $middleware->handle($job, fn () => 'ran');

		$this->assertSame('ran', $result);
		$this->assertFalse($job->released);
		Sleep::assertSequence([Sleep::for(1)->second()]);
	}

	public function testFailsWhenNoSlotFreesUpWithinTheMaximumWait(): void
	{
		// The clock does not move with the fake sleeps: the slot never frees up.
		Sleep::fake();
		$middleware = new WaitForRateLimit(self::LIMITER, max_wait_seconds: 3);
		$middleware->handle($this->makeJob(), fn () => 'ran');
		$job = $this->makeJob();
		$ran = false;

		try {
			$middleware->handle($job, function () use (&$ran): void {
				$ran = true;
			});
			$this->fail('The middleware should give up once the maximum wait is spent.');
		} catch (ExternalComponentFailedException $e) {
			$this->assertStringContainsString(self::LIMITER, $e->getMessage());
		}

		$this->assertFalse($ran);
		$this->assertFalse($job->released);
		Sleep::assertSleptTimes(3);
	}

	/**
	 * A queued job that records whether it was released back onto the queue.
	 */
	private function makeJob(): object
	{
		return new class() {
			public bool $released = false;

			public function release(int $delay = 0): void
			{
				$this->released = true;
			}
		};
	}
}
