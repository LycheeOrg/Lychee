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

namespace Tests\ImageProcessing\Photo;

use App\DTO\ImportMode;
use App\Enum\UserUploadTrustLevel;
use App\Image\Files\NativeLocalFile;
use App\Jobs\ImportImageJob;
use App\Models\Configs;
use Tests\Constants\TestConstants;
use Tests\Feature_v2\Base\BaseApiWithDataTest;
use Tests\Traits\UploadsPhotoModel;

/**
 * Feature 131 (FR-131-02, S-131-10): the position read from the file is kept
 * in `initial_*`, and a duplicate import with metadata resync never refills
 * a position the user edited or removed.
 */
class PhotoGpsHydrationTest extends BaseApiWithDataTest
{
	use UploadsPhotoModel;

	private const LATITUDE = 46.898392;
	private const LONGITUDE = 102.76863098;
	private const ALTITUDE = 1633.0;

	public function tearDown(): void
	{
		Configs::set('skip_duplicates', false);
		parent::tearDown();
	}

	public function testUploadKeepsFilePositionAsInitial(): void
	{
		$photo = $this->uploadPhotoModel(TestConstants::SAMPLE_FILE_MONGOLIA_IMAGE)->fresh();

		self::assertEqualsWithDelta(self::LATITUDE, $photo->latitude, 0.000001);
		self::assertEqualsWithDelta(self::LONGITUDE, $photo->longitude, 0.000001);
		self::assertEqualsWithDelta(self::ALTITUDE, $photo->altitude, 0.1);
		self::assertSame($photo->latitude, $photo->initial_latitude);
		self::assertSame($photo->longitude, $photo->initial_longitude);
		self::assertSame($photo->altitude, $photo->initial_altitude);
	}

	public function testResyncDoesNotRefillRemovedPosition(): void
	{
		$photo = $this->uploadPhotoModel(TestConstants::SAMPLE_FILE_MONGOLIA_IMAGE);
		$photo->forceFill(['latitude' => null, 'longitude' => null, 'altitude' => null])->save();

		$this->resyncImport();

		$photo = $photo->fresh();
		self::assertNull($photo->latitude);
		self::assertNull($photo->longitude);
		self::assertNull($photo->altitude);
		self::assertEqualsWithDelta(self::LATITUDE, $photo->initial_latitude, 0.000001);
	}

	public function testResyncDoesNotOverwriteEditedPosition(): void
	{
		$photo = $this->uploadPhotoModel(TestConstants::SAMPLE_FILE_MONGOLIA_IMAGE);
		$photo->forceFill(['latitude' => 10.5, 'longitude' => 20.5, 'altitude' => null])->save();

		$this->resyncImport();

		$photo = $photo->fresh();
		self::assertSame(10.5, $photo->latitude);
		self::assertSame(20.5, $photo->longitude);
		self::assertNull($photo->altitude);
	}

	/**
	 * A file with an altitude and no coordinates leaves only `initial_altitude`
	 * as backup: once the user removed the position, a resync must not bring
	 * the altitude back (PR #5116 review).
	 */
	public function testResyncDoesNotRefillRemovedAltitude(): void
	{
		$photo = $this->uploadPhotoModel(TestConstants::SAMPLE_FILE_MONGOLIA_IMAGE);
		$photo->forceFill([
			'latitude' => null, 'longitude' => null, 'altitude' => null,
			'initial_latitude' => null, 'initial_longitude' => null, 'initial_altitude' => self::ALTITUDE,
		])->save();

		$this->resyncImport();

		$photo = $photo->fresh();
		self::assertNull($photo->latitude);
		self::assertNull($photo->longitude);
		self::assertNull($photo->altitude);
		self::assertSame(self::ALTITUDE, $photo->initial_altitude);
	}

	public function testResyncFillsPhotoWithoutAnyPosition(): void
	{
		$photo = $this->uploadPhotoModel(TestConstants::SAMPLE_FILE_MONGOLIA_IMAGE);
		$photo->forceFill([
			'latitude' => null, 'longitude' => null, 'altitude' => null,
			'initial_latitude' => null, 'initial_longitude' => null, 'initial_altitude' => null,
		])->save();

		$this->resyncImport();

		$photo = $photo->fresh();
		self::assertEqualsWithDelta(self::LATITUDE, $photo->latitude, 0.000001);
		self::assertSame($photo->latitude, $photo->initial_latitude);
		self::assertSame($photo->longitude, $photo->initial_longitude);
		self::assertSame($photo->altitude, $photo->initial_altitude);
	}

	/**
	 * Imports the same file again as a duplicate whose metadata is resynced.
	 */
	private function resyncImport(): void
	{
		Configs::set('skip_duplicates', true);
		$job = new ImportImageJob(
			new NativeLocalFile(base_path(TestConstants::SAMPLE_FILE_MONGOLIA_IMAGE)),
			$this->admin->id,
			new ImportMode(skip_duplicates: true, resync_metadata: true),
			null,
			UserUploadTrustLevel::TRUSTED,
		);
		$job->withFakeQueueInteractions();
		app()->call([$job, 'handle']);
	}
}
