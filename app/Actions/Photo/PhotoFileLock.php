<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Actions\Photo;

use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;

/**
 * One writer of a photo's files at a time (Feature 126, FR-126-15, ADR-126-04).
 *
 * Taken by the resize of the original, the rotation and the S3 upload of a
 * size variant. Each reads the photo or the size variant again once it holds
 * the lock. Nothing that runs under the lock may take it again: on the sync
 * queue a dispatched job runs at once, in the same process.
 */
class PhotoFileLock
{
	/** Upper bound of one write (a large resize or S3 upload); released earlier when done. */
	public const EXPIRES_SECONDS = 600;
	public const WAIT_SECONDS = 10;

	public function __construct(
		private readonly int $wait_seconds = self::WAIT_SECONDS,
	) {
	}

	public static function key(string $photo_id): string
	{
		return 'photo_files:' . $photo_id;
	}

	/**
	 * @template T
	 *
	 * @param \Closure(): T $callback
	 *
	 * @return T
	 *
	 * @throws LockTimeoutException when another writer holds the lock longer than the wait
	 */
	public function hold(string $photo_id, \Closure $callback): mixed
	{
		return Cache::lock(self::key($photo_id), self::EXPIRES_SECONDS)->block($this->wait_seconds, $callback);
	}
}
