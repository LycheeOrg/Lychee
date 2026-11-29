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

use App\Constants\PhotoAlbum as PA;
use Illuminate\Support\Facades\DB;

trait RequiresEmptyPhotos
{
	use CleansPublicUploads;

	abstract protected function assertDatabaseCount($table, int $count, $connection = null);

	protected function setUpRequiresEmptyPhotos(): void
	{
		$this->setUpInteractsWithFilesystemPermissions();
		// Assert that photo table is empty
		$this->assertDatabaseCount(PA::PHOTO_ALBUM, 0);
		$this->assertDatabaseCount('size_variants', 0);
		$this->assertDatabaseCount('photos', 0);
		$this->assertDatabaseCount('palettes', 0);
		$this->assertDatabaseCount('jobs_history', 0);
		static::assertEquals(
			0,
			DB::table('statistics')->whereNotNull('photo_id')
				->count()
		);
	}

	protected function tearDownRequiresEmptyPhotos(): void
	{
		// Clean up remaining stuff from tests
		DB::table('palettes')->delete();
		DB::table(PA::PHOTO_ALBUM)->delete();
		DB::table('size_variants')->delete();
		DB::table('photos')->delete();
		DB::table('jobs_history')->delete();
		DB::table('statistics')->whereNotNull('photo_id')->delete();
	}
}
