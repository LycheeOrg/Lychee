<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2027 LycheeOrg.
 */

/**
 * @noinspection PhpDocMissingThrowsInspection
 * @noinspection PhpUnhandledExceptionInspection
 */

namespace Tests\ImageProcessing\Photo;

use App\Actions\Photo\ResizeOriginal\ResizeOriginal;
use App\Actions\Photo\ResizeOriginal\ResizeSettings;
use App\Enum\ResizeStatus;
use App\Enum\SizeVariantType;
use App\Enum\StorageDiskType;
use App\Models\Configs;
use App\Models\Photo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Constants\TestConstants;
use Tests\Feature_v2\Base\BaseApiWithDataTest;
use Tests\Traits\UploadsPhotoModel;

/**
 * Feature 126 (FR-126-05, S-126-10): the watermarked copy of the original
 * follows the resize.
 */
class ResizeOriginalWatermarkTest extends BaseApiWithDataTest
{
	use UploadsPhotoModel;

	protected function setUp(): void
	{
		parent::setUp();
		if (!extension_loaded('imagick')) {
			self::markTestSkipped('Imagick is needed for watermarks.');
		}
		$watermark = $this->uploadPhotoModel(TestConstants::SAMPLE_FILE_PNG);
		Configs::set('imagick', true);
		Configs::set('watermark_enabled', true);
		Configs::set('watermark_photo_id', $watermark->id);
		Configs::set('watermark_original', true);
	}

	protected function tearDown(): void
	{
		Configs::set('watermark_enabled', false);
		Configs::set('watermark_photo_id', '');
		Configs::set('watermark_original', false);
		parent::tearDown();
	}

	private function resize(Photo $photo): ResizeStatus
	{
		$settings = new ResizeSettings(enabled: true, existing_enabled: true, max_long_edge: 1000, max_short_edge: 0, update_checksum: false);

		return resolve(ResizeOriginal::class)->do($photo, $settings)->status;
	}

	private static function disk(): \Illuminate\Contracts\Filesystem\Filesystem
	{
		return Storage::disk(StorageDiskType::LOCAL->value);
	}

	public function testWatermarkedOriginalIsRemade(): void
	{
		$photo = $this->uploadPhotoModel(TestConstants::SAMPLE_FILE_NIGHT_IMAGE);
		$old_watermarked = $photo->size_variants->getOriginal()->short_path_watermarked;
		self::assertNotNull($old_watermarked);

		self::assertSame(ResizeStatus::RESIZED, $this->resize($photo));

		$original = $photo->fresh('size_variants')->size_variants->getOriginal();
		self::assertNotNull($original->short_path_watermarked);
		self::assertNotSame($old_watermarked, $original->short_path_watermarked);
		self::assertFalse(self::disk()->exists($old_watermarked));
		$size = getimagesize(self::disk()->path($original->short_path_watermarked));
		self::assertSame([1000, 667], [$size[0], $size[1]]);
	}

	public function testWatermarkedCopyIsDroppedWhenWatermarkingIsOff(): void
	{
		$photo = $this->uploadPhotoModel(TestConstants::SAMPLE_FILE_NIGHT_IMAGE);
		$old_watermarked = $photo->size_variants->getOriginal()->short_path_watermarked;
		self::assertNotNull($old_watermarked);
		Configs::set('watermark_enabled', false);

		self::assertSame(ResizeStatus::RESIZED, $this->resize($photo));

		self::assertNull($photo->fresh('size_variants')->size_variants->getOriginal()->short_path_watermarked);
		self::assertFalse(self::disk()->exists($old_watermarked));
	}

	/**
	 * Feature 136, S-136-17 (FR-136-09): the old watermarked copy stays when
	 * a row of another photo still names it.
	 */
	public function testAnOldWatermarkedCopyAnotherPhotosRowNamesIsKept(): void
	{
		$photo = $this->uploadPhotoModel(TestConstants::SAMPLE_FILE_NIGHT_IMAGE);
		$old_watermarked = $photo->size_variants->getOriginal()->short_path_watermarked;
		self::assertNotNull($old_watermarked);
		$twin = Photo::factory()->owned_by($this->userMayUpload2)->in($this->album2)->create();
		DB::table('size_variants')->where('photo_id', '=', $twin->id)->where('type', '=', SizeVariantType::ORIGINAL)->update(['short_path_watermarked' => $old_watermarked]);

		self::assertSame(ResizeStatus::RESIZED, $this->resize($photo));

		self::assertNotSame($old_watermarked, $photo->fresh('size_variants')->size_variants->getOriginal()->short_path_watermarked);
		self::assertTrue(self::disk()->exists($old_watermarked));
		self::disk()->delete($old_watermarked);
	}
}
