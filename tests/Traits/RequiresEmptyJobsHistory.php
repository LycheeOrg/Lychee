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

namespace Tests\Traits;

use Illuminate\Support\Facades\DB;

/**
 * Jobs record their runs in `jobs_history`: each test starts without any (Feature 120, FR-120-07).
 */
trait RequiresEmptyJobsHistory
{
	abstract protected function assertDatabaseCount($table, int $count, $connection = null);

	protected function setUpRequiresEmptyJobsHistory(): void
	{
		$this->assertDatabaseCount('jobs_history', 0);
	}

	protected function tearDownRequiresEmptyJobsHistory(): void
	{
		DB::table('jobs_history')->delete();
	}
}
