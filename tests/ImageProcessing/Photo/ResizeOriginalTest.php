<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

/**
 * @noinspection PhpDocMissingThrowsInspection
 * @noinspection PhpUnhandledExceptionInspection
 */

namespace Tests\ImageProcessing\Photo;

use App\Actions\Photo\ResizeOriginal\ResizeOriginal;
use App\Actions\Photo\ResizeOriginal\ResizeSettings;
use App\Enum\ResizeSkipReason;
use App\Enum\ResizeStatus;
use App\Models\Photo;
use App\Models\SizeVariant;
use Tests\Constants\TestConstants;
use Tests\Feature_v2\Base\BaseApiWithDataTest;
use Tests\Traits\UploadsPhotoModel;

/**
 * Feature 126: the resize action rewrites the original file and its row
 * (FR-126-02, FR-126-06, NFR-126-01; S-126-02, S-126-04, S-126-05, S-126-08, S-126-09).
 */
class ResizeOriginalTest extends BaseApiWithDataTest
{
	use UploadsPhotoModel;

	/** @var string[] */
	private array $cleanup = [];

	public function tearDown(): void
	{
		foreach ($this->cleanup as $path) {
			if (is_link($path) || is_file($path)) {
				unlink($path);
			}
		}
		parent::tearDown();
	}

	private static function settings(int $long = 200, int $short = 150, bool $update_checksum = false): ResizeSettings
	{
		return new ResizeSettings(
			enabled: true,
			existing_enabled: true,
			max_long_edge: $long,
			max_short_edge: $short,
			update_checksum: $update_checksum,
		);
	}

	private function resize(Photo $photo, ResizeSettings $settings): \App\Actions\Photo\ResizeOriginal\ResizeOutcome
	{
		return resolve(ResizeOriginal::class)->do($photo, $settings);
	}

	private static function freshOriginal(Photo $photo): SizeVariant
	{
		return $photo->fresh('size_variants')->size_variants->getOriginal();
	}

	public function testResizesJpegInPlaceOfTheRow(): void
	{
		$photo = $this->uploadPhotoModel(TestConstants::SAMPLE_FILE_NIGHT_IMAGE);
		// Copies: the action updates the loaded model in place.
		$before = clone $photo->size_variants->getOriginal();
		$old_path = $this->originalPath($before);

		$outcome = $this->resize($photo, self::settings());

		self::assertSame(ResizeStatus::RESIZED, $outcome->status);
		$after = self::freshOriginal($photo);
		self::assertSame($before->id, $after->id);
		self::assertSame(200, $after->width);
		self::assertSame(133, $after->height);
		self::assertEqualsWithDelta(200 / 133, $after->ratio, 0.001);
		self::assertNotSame($before->short_path, $after->short_path);
		self::assertStringEndsWith('.jpg', $after->short_path);
		self::assertFileDoesNotExist($old_path);
		$new_path = $this->originalPath($after);
		self::assertFileExists($new_path);
		self::assertSame(filesize($new_path), $after->filesize);
		self::assertSame([200, 133], array_slice(getimagesize($new_path), 0, 2));
	}

	public function testPngStaysPng(): void
	{
		$photo = $this->uploadPhotoModel(TestConstants::SAMPLE_FILE_PNG);

		$outcome = $this->resize($photo, self::settings(long: 200, short: 0));

		self::assertSame(ResizeStatus::RESIZED, $outcome->status);
		$after = self::freshOriginal($photo);
		self::assertSame([200, 150], [$after->width, $after->height]);
		self::assertStringEndsWith('.png', $after->short_path);
		self::assertSame('image/png', mime_content_type($this->originalPath($after)));
	}

	public function testWithinLimitsIsSkipped(): void
	{
		$photo = $this->uploadPhotoModel(TestConstants::SAMPLE_FILE_PNG);
		$before = clone $photo->size_variants->getOriginal();

		$outcome = $this->resize($photo, self::settings(long: 400, short: 300));

		self::assertSame(ResizeStatus::SKIPPED, $outcome->status);
		self::assertSame(ResizeSkipReason::WITHIN_LIMITS, $outcome->reason);
		self::assertSame($before->short_path, self::freshOriginal($photo)->short_path);
	}

	public function testChecksumsUnchangedByDefault(): void
	{
		$photo = $this->uploadPhotoModel(TestConstants::SAMPLE_FILE_NIGHT_IMAGE);
		$checksum = $photo->checksum;
		$original_checksum = $photo->original_checksum;

		$this->resize($photo, self::settings());

		$photo->refresh();
		self::assertSame($checksum, $photo->checksum);
		self::assertSame($original_checksum, $photo->original_checksum);
	}

	public function testChecksumFollowsTheFileWhenEnabled(): void
	{
		$photo = $this->uploadPhotoModel(TestConstants::SAMPLE_FILE_NIGHT_IMAGE);
		$original_checksum = $photo->original_checksum;

		$this->resize($photo, self::settings(update_checksum: true));

		$photo->refresh();
		self::assertSame(sha1_file($this->originalPath(self::freshOriginal($photo))), $photo->checksum);
		self::assertSame($original_checksum, $photo->original_checksum);
	}

	public function testSymlinkedOriginalIsSkipped(): void
	{
		$photo = $this->uploadPhotoModel(TestConstants::SAMPLE_FILE_NIGHT_IMAGE);
		$path = $this->originalPath($photo->size_variants->getOriginal());
		$linked = sys_get_temp_dir() . '/lychee-126-' . bin2hex(random_bytes(6)) . '.jpg';
		rename($path, $linked);
		symlink($linked, $path);
		// The link goes first: a dangling link breaks the uploads clean-up.
		$this->cleanup[] = $path;
		$this->cleanup[] = $linked;
		$hash = sha1_file($linked);

		$outcome = $this->resize($photo, self::settings());

		self::assertSame(ResizeStatus::SKIPPED, $outcome->status);
		self::assertSame(ResizeSkipReason::SYMLINK, $outcome->reason);
		self::assertTrue(is_link($path));
		self::assertSame($hash, sha1_file($linked));
	}

	public function testCorruptOriginalFailsAndKeepsEverything(): void
	{
		$photo = $this->uploadPhotoModel(TestConstants::SAMPLE_FILE_NIGHT_IMAGE);
		$before = clone $photo->size_variants->getOriginal();
		$path = $this->originalPath($before);
		file_put_contents($path, 'not an image');
		$this->catchFailureSilence = ['App\Exceptions\MediaFileOperationException', 'App\Exceptions\ImageProcessingException'];

		$outcome = $this->resize($photo, self::settings());

		self::assertSame(ResizeStatus::FAILED, $outcome->status);
		self::assertNotNull($outcome->error);
		$after = self::freshOriginal($photo);
		self::assertSame($before->short_path, $after->short_path);
		self::assertSame($before->width, $after->width);
		self::assertSame('not an image', file_get_contents($path));
	}
}
