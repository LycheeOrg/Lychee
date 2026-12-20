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

namespace Tests\Unit\Services;

use App\Models\Photo;
use App\Services\GpsModification;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\AbstractTestCase;

/**
 * Covers {@see GpsModification}: a photo's position differs from the one
 * read from its file (FR-131-07, ADR-131-01).
 */
class GpsModificationTest extends AbstractTestCase
{
	public function testUnmodifiedWhenEqualToFile(): void
	{
		$photo = $this->photo([46.898392, 102.768631, 1633.0], [46.898392, 102.768631, 1633.0]);

		self::assertFalse(GpsModification::isModified($photo));
	}

	public function testUnmodifiedWithoutAnyPosition(): void
	{
		$photo = $this->photo([null, null, null], [null, null, null]);

		self::assertFalse(GpsModification::isModified($photo));
	}

	public function testModifiedWhenLatitudeDiffers(): void
	{
		$photo = $this->photo([46.9, 102.768631, 1633.0], [46.898392, 102.768631, 1633.0]);

		self::assertTrue(GpsModification::isModified($photo));
	}

	public function testModifiedWhenLongitudeDiffers(): void
	{
		$photo = $this->photo([46.898392, 102.7, 1633.0], [46.898392, 102.768631, 1633.0]);

		self::assertTrue(GpsModification::isModified($photo));
	}

	public function testModifiedWhenOnlyAltitudeDiffers(): void
	{
		$photo = $this->photo([46.898392, 102.768631, 10.0], [46.898392, 102.768631, 1633.0]);

		self::assertTrue(GpsModification::isModified($photo));
	}

	public function testModifiedWhenPositionRemoved(): void
	{
		$photo = $this->photo([null, null, null], [46.898392, 102.768631, 1633.0]);

		self::assertTrue(GpsModification::isModified($photo));
	}

	public function testModifiedWhenPositionAddedToPhotoWithoutOne(): void
	{
		$photo = $this->photo([46.898392, 102.768631, null], [null, null, null]);

		self::assertTrue(GpsModification::isModified($photo));
	}

	public function testDifferencesBelowColumnPrecisionAreIgnored(): void
	{
		$photo = $this->photo([46.898392000000001, 102.768631000000002, 1633.00001], [46.898392, 102.768631, 1633.0]);

		self::assertFalse(GpsModification::isModified($photo));
	}

	public function testRoundingToColumnPrecision(): void
	{
		self::assertSame(46.12345679, GpsModification::roundLatitude(46.123456789));
		self::assertSame(-102.12345679, GpsModification::roundLongitude(-102.123456789));
		self::assertSame(1633.1235, GpsModification::roundAltitude(1633.123456));
		self::assertNull(GpsModification::roundLatitude(null));
		self::assertNull(GpsModification::roundLongitude(null));
		self::assertNull(GpsModification::roundAltitude(null));
	}

	// ── fillFromFile (FR-131-02): one rule for the upload, a resync and `lychee:video_data` ──

	public function testFillFromFileWritesPositionAndBackupToPhotoWithNeither(): void
	{
		$photo = $this->photo([null, null, null], [null, null, null]);

		GpsModification::fillFromFile($photo, 46.898392, 102.76863098, 1633.0);

		self::assertSame([46.898392, 102.76863098, 1633.0], [$photo->latitude, $photo->longitude, $photo->altitude]);
		self::assertSame([46.898392, 102.76863098, 1633.0], [$photo->initial_latitude, $photo->initial_longitude, $photo->initial_altitude]);
	}

	/**
	 * @param array{0:?float,1:?float,2:?float} $current
	 * @param array{0:?float,1:?float,2:?float} $initial
	 */
	#[DataProvider('photosWithPositionOrBackup')]
	public function testFillFromFileLeavesPhotoWithPositionOrBackup(array $current, array $initial): void
	{
		$photo = $this->photo($current, $initial);

		GpsModification::fillFromFile($photo, 46.898392, 102.76863098, 1633.0);

		self::assertSame($current, [$photo->latitude, $photo->longitude, $photo->altitude]);
		self::assertSame($initial, [$photo->initial_latitude, $photo->initial_longitude, $photo->initial_altitude]);
	}

	/**
	 * @return array<string,array{0:array{0:?float,1:?float,2:?float},1:array{0:?float,1:?float,2:?float}}>
	 */
	public static function photosWithPositionOrBackup(): array
	{
		return [
			'edited' => [[10.5, 20.5, null], [51.81738, 5.86694306, 83.1]],
			'removed' => [[null, null, null], [51.81738, 5.86694306, 83.1]],
			'set by hand on a photo without file position' => [[10.5, 20.5, null], [null, null, null]],
			'altitude only' => [[null, null, 83.1], [null, null, 83.1]],
			'altitude only, removed' => [[null, null, null], [null, null, 83.1]],
		];
	}

	/**
	 * @param array{0:?float,1:?float,2:?float} $current latitude, longitude, altitude
	 * @param array{0:?float,1:?float,2:?float} $initial initial latitude, longitude, altitude
	 */
	private function photo(array $current, array $initial): Photo
	{
		$photo = new Photo();
		$photo->latitude = $current[0];
		$photo->longitude = $current[1];
		$photo->altitude = $current[2];
		$photo->initial_latitude = $initial[0];
		$photo->initial_longitude = $initial[1];
		$photo->initial_altitude = $initial[2];

		return $photo;
	}
}
