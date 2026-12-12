<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\DTO;

/**
 * Immutable value object returned by AdminStatsService.
 */
readonly class AdminStatsOverview
{
	public function __construct(
		public int $photos_count,
		public int $albums_count,
		public int $users_count,
		public int $storage_bytes,
		public int $queued_jobs,
		public int $failed_jobs_24h,
		public ?string $last_successful_job_at,
		public string $cached_at,
		/** @var string[] */
		public array $errors,
	) {
	}
}
