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

use App\Enum\StorageDiskType;
use App\Jobs\ResizeOriginalJob;
use App\Jobs\UploadSizeVariantToS3Job;
use App\Models\Configs;
use App\Models\Photo;
use App\Models\Purchasable;
use App\Repositories\ConfigManager;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Constants\TestConstants;
use Tests\Feature_v2\Base\BaseApiWithDataTest;
use Tests\Traits\RequireSE;
use Tests\Traits\UploadsPhotoModel;

/**
 * Feature 126: uploads are resized by the upload pipeline
 * (FR-126-01, FR-126-10 … 12, FR-126-14; S-126-01 … 03, S-126-07,
 * S-126-14, S-126-15, S-126-17 … 19, S-126-21, S-126-28).
 */
class PhotoAutoResizeTest extends BaseApiWithDataTest
{
	use RequireSE;
	use UploadsPhotoModel;

	protected function setUp(): void
	{
		parent::setUp();
		// Before any request: the request scopes the licence it resolves.
		$this->requireSe();
		Config::set('features.v8', true);
		Configs::set('auto_resize_original_enabled', true);
		Configs::set('auto_resize_original_max_long_edge', 200);
		Configs::set('auto_resize_original_max_short_edge', 150);
	}

	protected function tearDown(): void
	{
		Configs::set('auto_resize_original_enabled', false);
		Configs::set('auto_resize_original_max_long_edge', 3840);
		Configs::set('auto_resize_original_max_short_edge', 2160);
		Configs::set('auto_resize_original_update_checksum', false);
		$this->resetSe();
		parent::tearDown();
	}

	/**
	 * @return int[] width and height of the stored original
	 */
	private static function originalSize(Photo $photo): array
	{
		$original = $photo->fresh('size_variants')->size_variants->getOriginal();

		return [$original->width, $original->height];
	}

	public function testOffLeavesTheOriginal(): void
	{
		Configs::set('auto_resize_original_enabled', false);

		self::assertSame([6720, 4480], self::originalSize($this->uploadPhotoModel(TestConstants::SAMPLE_FILE_NIGHT_IMAGE)));
	}

	public function testJpegIsResized(): void
	{
		$photo = $this->uploadPhotoModel(TestConstants::SAMPLE_FILE_NIGHT_IMAGE);

		self::assertSame([200, 133], self::originalSize($photo));
		$path = $this->originalPath($photo->fresh('size_variants')->size_variants->getOriginal());
		self::assertSame([200, 133], array_slice(getimagesize($path), 0, 2));
	}

	public function testPngIsResized(): void
	{
		self::assertSame([200, 150], self::originalSize($this->uploadPhotoModel(TestConstants::SAMPLE_FILE_PNG)));
	}

	public function testWithinLimitsDispatchesNothing(): void
	{
		Configs::set('auto_resize_original_max_long_edge', 10000);
		Configs::set('auto_resize_original_max_short_edge', 0);
		Bus::fake([ResizeOriginalJob::class]);

		self::assertSame([400, 300], self::originalSize($this->uploadPhotoModel(TestConstants::SAMPLE_FILE_PNG)));
		Bus::assertNotDispatched(ResizeOriginalJob::class);
	}

	/**
	 * @return array<string,array{string}>
	 */
	public static function ineligibleProvider(): array
	{
		return [
			'gif' => [TestConstants::SAMPLE_FILE_GIF],
			'360 photo' => [TestConstants::SAMPLE_FILE_PHOTOSPHERE],
			'video' => [TestConstants::SAMPLE_FILE_GAMING_VIDEO],
		];
	}

	#[DataProvider('ineligibleProvider')]
	public function testIneligibleUploadsDispatchNothing(string $filename): void
	{
		Bus::fake([ResizeOriginalJob::class]);

		$this->uploadPhotoModel($filename);

		Bus::assertNotDispatched(ResizeOriginalJob::class);
	}

	/**
	 * Q-126-15 A: an upload into an album the shop offers keeps its full size.
	 */
	public function testUploadIntoAShopAlbumIsNotResized(): void
	{
		Purchasable::factory()->forAlbum($this->album5->id)->create();

		self::assertSame([6720, 4480], self::originalSize($this->uploadPhotoModel(TestConstants::SAMPLE_FILE_NIGHT_IMAGE)));
	}

	public function testMotionPhotoStillIsResizedAndItsVideoKept(): void
	{
		if (!is_executable('/usr/bin/exiftool') || !resolve(ConfigManager::class)->getValueAsBool('has_ffmpeg')) {
			self::markTestSkipped('exiftool and ffmpeg are needed for motion photos.');
		}
		$photo = $this->uploadPhotoModel(TestConstants::SAMPLE_FILE_GMP_IMAGE);
		$video = $photo->size_variants->getLive()?->short_path;
		self::assertNotNull($video);

		self::assertSame([150, 200], self::originalSize($photo));
		self::assertSame($video, $photo->fresh()->size_variants->getLive()?->short_path);
		self::assertTrue(Storage::disk(StorageDiskType::LOCAL->value)->exists($video));
	}

	public function testFullSizeUploadIsStillADuplicate(): void
	{
		Configs::set('auto_resize_original_update_checksum', true);
		$photo = $this->uploadPhotoModel(TestConstants::SAMPLE_FILE_NIGHT_IMAGE);
		self::assertSame([200, 133], self::originalSize($photo));
		$count = Photo::query()->count();

		$response = $this->actingAs($this->admin)->upload('Photo', filename: TestConstants::SAMPLE_FILE_NIGHT_IMAGE, album_id: $this->album5->id);
		$this->assertCreated($response);

		self::assertSame($count, Photo::query()->count());
	}

	public function testNoLicenceNoResize(): void
	{
		$this->resetSe();

		self::assertSame([6720, 4480], self::originalSize($this->uploadPhotoModel(TestConstants::SAMPLE_FILE_NIGHT_IMAGE)));
	}

	public function testV8OffNoResize(): void
	{
		Config::set('features.v8', false);

		self::assertSame([6720, 4480], self::originalSize($this->uploadPhotoModel(TestConstants::SAMPLE_FILE_NIGHT_IMAGE)));
	}

	public function testKeepOriginalUntouchedDoesNotBlock(): void
	{
		Configs::set('keep_original_untouched', true);
		Configs::set('auto_fix_orientation', true);

		// Stored 1512 × 2016 with orientation 6: upright 2016 × 1512.
		self::assertSame([200, 150], self::originalSize($this->uploadPhotoModel('tests/Samples/orientation-90.jpg')));
	}

	public function testS3UploadWaitsForTheResize(): void
	{
		Config::set('features.use-s3', true);
		Bus::fake([ResizeOriginalJob::class, UploadSizeVariantToS3Job::class]);

		try {
			$this->uploadPhotoModel(TestConstants::SAMPLE_FILE_PNG);
		} finally {
			Config::set('features.use-s3', false);
		}

		Bus::assertDispatched(ResizeOriginalJob::class, fn (ResizeOriginalJob $job): bool => $job->then_upload_to_s3);
		Bus::assertNotDispatched(UploadSizeVariantToS3Job::class);
	}

	public function testS3UploadAsUsualWithoutResize(): void
	{
		Configs::set('auto_resize_original_enabled', false);
		Config::set('features.use-s3', true);
		Bus::fake([ResizeOriginalJob::class, UploadSizeVariantToS3Job::class]);

		try {
			$this->uploadPhotoModel(TestConstants::SAMPLE_FILE_PNG);
		} finally {
			Config::set('features.use-s3', false);
		}

		Bus::assertNotDispatched(ResizeOriginalJob::class);
		Bus::assertDispatched(UploadSizeVariantToS3Job::class);
	}
}
