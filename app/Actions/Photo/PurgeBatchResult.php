<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Actions\Photo;

/**
 * Outcome of one committed batch of a purge run (Feature 119, DO-119-04).
 */
final readonly class PurgeBatchResult
{
	/**
	 * @param int               $purged   photos deleted
	 * @param int               $restored photos taken out of the trash because they had an album link again
	 * @param array<int,object> $jobs     jobs to dispatch now that the batch is committed
	 */
	public function __construct(
		public int $purged,
		public int $restored,
		public array $jobs,
	) {
	}
}
