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
use Illuminate\Cache\RateLimiter as CacheRateLimiter;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Cache\Repository;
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

		$result = (new WaitForRateLimit(self::LIMITER))->handle($job, fn (): string => 'ran');

		$this->assertSame('ran', $result);
		$this->assertFalse($job->released);
		Sleep::assertNeverSlept();
	}

	public function testWaitsForTheNextSlotInsteadOfReleasingTheJob(): void
	{
		Sleep::fake(syncWithCarbon: true);
		$middleware = new WaitForRateLimit(self::LIMITER);
		$middleware->handle($this->makeJob(), fn (): string => 'ran');
		$job = $this->makeJob();

		$result = $middleware->handle($job, fn (): string => 'ran');

		$this->assertSame('ran', $result);
		$this->assertFalse($job->released);
		Sleep::assertSequence([Sleep::for(1000)->milliseconds()]);
	}

	public function testFailsWhenNoSlotFreesUpWithinTheMaximumWait(): void
	{
		Sleep::fake(syncWithCarbon: true);
		$this->useScriptedLimiter(rejections: PHP_INT_MAX, probe_ms: 0);
		$job = $this->makeJob();

		$this->assertGivesUp(new WaitForRateLimit(self::LIMITER, max_wait_seconds: 3), $job);

		$this->assertFalse($job->released);
		Sleep::assertSleptTimes(3);
	}

	/**
	 * Probes of 200 ms between sleeps of 1 s: the 26th probe gets a slot at
	 * 30.2 s, past the 30 s budget, so the job must not run.
	 */
	public function testCountsTheTimeSpentProbingTheLimiter(): void
	{
		Sleep::fake(syncWithCarbon: true);
		$this->useScriptedLimiter(rejections: 25, probe_ms: 200);

		$this->assertGivesUp(new WaitForRateLimit(self::LIMITER, max_wait_seconds: 30), $this->makeJob());

		Sleep::assertSleptTimes(25);
		$this->assertSame('12:00:30.200', Carbon::now()->format('H:i:s.v'));
	}

	/**
	 * Probes of 300 ms against a 2 s budget: after the first sleep and the
	 * second probe, only 400 ms are left.
	 */
	public function testCapsTheLastSleepAtTheRemainingBudget(): void
	{
		Sleep::fake(syncWithCarbon: true);
		$this->useScriptedLimiter(rejections: PHP_INT_MAX, probe_ms: 300);

		$this->assertGivesUp(new WaitForRateLimit(self::LIMITER, max_wait_seconds: 2), $this->makeJob());

		Sleep::assertSequence([Sleep::for(1000)->milliseconds(), Sleep::for(400)->milliseconds()]);
	}

	private function assertGivesUp(WaitForRateLimit $middleware, object $job): void
	{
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
	}

	/**
	 * Replace the rate limiter with one whose every probe takes $probe_ms on
	 * the test clock and refuses the first $rejections slots.
	 */
	private function useScriptedLimiter(int $rejections, int $probe_ms): void
	{
		$limiter = new class(app('cache')->driver(), $rejections, $probe_ms) extends CacheRateLimiter {
			public function __construct(
				Repository $cache,
				private int $rejections,
				private int $probe_ms,
			) {
				parent::__construct($cache);
			}

			public function increment($key, $decay_seconds = 60, $amount = 1)
			{
				Carbon::setTestNow(Carbon::now()->addMilliseconds($this->probe_ms));

				return $this->rejections-- > 0 ? PHP_INT_MAX : 1;
			}

			public function availableIn($key)
			{
				return 1;
			}
		};
		$limiter->for(self::LIMITER, fn () => Limit::perSecond(1));
		$this->app->instance(CacheRateLimiter::class, $limiter);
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
