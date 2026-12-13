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

namespace Tests\Feature_v2\Photo;

use App\Models\Photo;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Tests\Feature_v2\Base\BaseApiWithDataTest;

/**
 * Feature 131 (FR-131-01, S-131-11): the backfill migration copies the
 * current position into `initial_*` for rows that have no backup yet.
 */
class InitialGpsBackfillTest extends BaseApiWithDataTest
{
	public function testBackfillCopiesCurrentPosition(): void
	{
		$photo = Photo::factory()->owned_by($this->userMayUpload1)->with_GPS_coordinates()->in($this->album1)->create();
		DB::table('photos')->where('id', '=', $photo->id)->update([
			'initial_latitude' => null,
			'initial_longitude' => null,
			'initial_altitude' => null,
		]);

		$this->runBackfillMigration();

		$photo->refresh();
		self::assertSame(51.81738, $photo->initial_latitude);
		self::assertSame(5.86694306, $photo->initial_longitude);
		self::assertSame(83.1, $photo->initial_altitude);
	}

	public function testBackfillKeepsExistingBackup(): void
	{
		$photo = Photo::factory()->owned_by($this->userMayUpload1)->with_GPS_coordinates()->in($this->album1)->create();
		DB::table('photos')->where('id', '=', $photo->id)->update(['latitude' => 10.5, 'longitude' => 20.5]);

		$this->runBackfillMigration();

		$photo->refresh();
		self::assertSame(51.81738, $photo->initial_latitude);
		self::assertSame(5.86694306, $photo->initial_longitude);
	}

	private function runBackfillMigration(): void
	{
		/** @var Migration $migration */
		$migration = require base_path('database/migrations/2026_12_13_000002_backfill_initial_gps_of_photos.php');
		$migration->up();
	}
}
