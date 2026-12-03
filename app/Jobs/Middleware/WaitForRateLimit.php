<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Jobs\Middleware;

use App\Exceptions\ExternalComponentFailedException;
use Illuminate\Queue\Middleware\RateLimited;
use Illuminate\Support\Sleep;

/**
 * Throttles a job by waiting for a free slot of a named rate limiter.
 *
 * Laravel's {@see RateLimited} releases a throttled job back onto the queue
 * instead. On a worker every release counts as an attempt, so a batch larger
 * than the worker's `--tries` times the rate fails with
 * MaxAttemptsExceededException; on the sync queue a release silently drops
 * the job. Waiting avoids both.
 *
 * A slot is taken by hitting the limiter first and reading the count after:
 * on a store with an atomic increment (database, redis) two processes cannot
 * both take the last slot. With several limits, a slot taken in one of them
 * is lost when another one is full.
 */
class WaitForRateLimit extends RateLimited
{
	/**
	 * @param string $limiter_name     the rate limiter registered with RateLimiter::for()
	 * @param int    $max_wait_seconds how long to wait for a slot before giving up
	 */
	public function __construct(string $limiter_name, private int $max_wait_seconds = 30)
	{
		parent::__construct($limiter_name);
	}

	/**
	 * Wait until every limit grants a slot, then run the job.
	 *
	 * @param mixed        $job
	 * @param callable     $next
	 * @param array<mixed> $limits the limits as {@see RateLimited::handle()} builds them
	 *
	 * @return mixed
	 *
	 * @throws ExternalComponentFailedException when no slot frees up within the maximum wait
	 */
	protected function handleJob($job, $next, array $limits)
	{
		$waited = 0;
		while (($wait = $this->secondsUntilSlot($limits)) > 0) {
			$waited += $wait;
			$this->ensureWithinMaxWait($waited);
			Sleep::for($wait)->seconds();
		}

		return $next($job);
	}

	/**
	 * Take a slot in every limit.
	 *
	 * @param array<int,object{key:string,maxAttempts:int,decaySeconds:int}> $limits
	 *
	 * @return int 0 when every limit granted a slot, otherwise the seconds (at least 1) until the fullest one frees up
	 */
	private function secondsUntilSlot(array $limits): int
	{
		$wait = 0;
		foreach ($limits as $limit) {
			if ($this->limiter->hit($limit->key, $limit->decaySeconds) > $limit->maxAttempts) {
				$wait = max($wait, $this->limiter->availableIn($limit->key), 1);
			}
		}

		return $wait;
	}

	/**
	 * @throws ExternalComponentFailedException
	 */
	private function ensureWithinMaxWait(int $waited): void
	{
		if ($waited > $this->max_wait_seconds) {
			throw new ExternalComponentFailedException(sprintf('No slot of the "%s" rate limit freed up within %d seconds.', $this->limiterName, $this->max_wait_seconds));
		}
	}
}
