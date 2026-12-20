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

namespace Tests\ImageProcessing\Commands;

use App\Enum\SizeVariantType;
use App\Models\Photo;
use Illuminate\Support\Facades\DB;
use Tests\Constants\TestConstants;
use Tests\Feature_v2\Base\BaseApiWithDataTest;
use Tests\Traits\CreatePhoto;
use Tests\Traits\RequiresFFMpeg;

class VideoDataTest extends BaseApiWithDataTest
{
	use RequiresFFMpeg;
	use CreatePhoto;

	public const COMMAND = 'lychee:video_data';

	public function testThumbRecreation(): void
	{
		$this->assertHasFFMpegOrSkip();

		$photo1 = $this->createPhoto(TestConstants::SAMPLE_FILE_TRAIN_VIDEO);

		// Remove the size variant "thumb" from disk and from DB
		\Safe\unlink(public_path($this->dropUrlPrefix($photo1['size_variants']['thumb']['url'])));
		DB::table('size_variants')
			->where('photo_id', '=', $photo1['id'])
			->where('type', '=', SizeVariantType::THUMB)
			->delete();

		// Re-create it
		$this->artisan(self::COMMAND)
			->assertExitCode(0);

		// Get updated video and check if thumb has been re-created
		$response = $this->getJsonWithData('Album::photos', ['album_id' => 'unsorted']);
		$this->assertOk($response);
		$photo2 = $response->json('photos.0');
		self::assertNotNull($photo2['size_variants']['thumb']);
		self::assertEquals($photo1['size_variants']['thumb']['width'], $photo2['size_variants']['thumb']['width']);
		self::assertEquals($photo1['size_variants']['thumb']['height'], $photo2['size_variants']['thumb']['height']);
		self::assertFileExists(public_path($this->dropUrlPrefix($photo2['size_variants']['thumb']['url'])));
	}

	/**
	 * Feature 131 (FR-131-02, PR #5116 review): a position the user removed
	 * is not read back from the file.
	 */
	public function testKeepsRemovedPosition(): void
	{
		$this->assertHasFFMpegOrSkip();
		$photo = $this->videoWithoutThumb();
		self::assertNotNull($photo->initial_latitude);
		$photo->forceFill(['latitude' => null, 'longitude' => null, 'altitude' => null])->save();

		$this->artisan(self::COMMAND)->assertExitCode(0);

		$photo = $photo->fresh();
		self::assertNull($photo->latitude);
		self::assertNull($photo->longitude);
		self::assertNull($photo->altitude);
	}

	/**
	 * Feature 131 (FR-131-02): a position the command fills is backed up too,
	 * so it does not count as edited.
	 */
	public function testFillsPositionWithItsBackup(): void
	{
		$this->assertHasFFMpegOrSkip();
		$photo = $this->videoWithoutThumb();
		$photo->forceFill([
			'latitude' => null, 'longitude' => null, 'altitude' => null,
			'initial_latitude' => null, 'initial_longitude' => null, 'initial_altitude' => null,
		])->save();

		$this->artisan(self::COMMAND)->assertExitCode(0);

		$photo = $photo->fresh();
		self::assertEqualsWithDelta(52.2097, $photo->latitude, 0.0001);
		self::assertEqualsWithDelta(-0.8955, $photo->longitude, 0.0001);
		self::assertSame($photo->latitude, $photo->initial_latitude);
		self::assertSame($photo->longitude, $photo->initial_longitude);
		self::assertSame($photo->altitude, $photo->initial_altitude);
	}

	/**
	 * Uploads `train.mov` (which carries a position) and drops its thumb, so
	 * the command picks it up.
	 */
	private function videoWithoutThumb(): Photo
	{
		$uploaded = $this->createPhoto(TestConstants::SAMPLE_FILE_TRAIN_VIDEO);
		\Safe\unlink(public_path($this->dropUrlPrefix($uploaded['size_variants']['thumb']['url'])));
		DB::table('size_variants')
			->where('photo_id', '=', $uploaded['id'])
			->where('type', '=', SizeVariantType::THUMB)
			->delete();

		return Photo::findOrFail($uploaded['id']);
	}
}