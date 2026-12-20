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
use App\Enum\ResizeStatus;
use App\Models\Configs;
use App\Models\Photo;
use Illuminate\Support\Facades\Log;
use Tests\Constants\TestConstants;
use Tests\Feature_v2\Base\BaseApiWithDataTest;
use Tests\Traits\UploadsPhotoModel;

/**
 * Feature 126 (FR-126-03, Q-126-02 A, S-126-16): the resized original keeps
 * its metadata, upright with orientation 1; GD without exiftool drops it and
 * says so.
 */
class ResizeOriginalMetadataTest extends BaseApiWithDataTest
{
	use UploadsPhotoModel;

	private const EXIFTOOL_PATH = '/usr/bin/exiftool';

	protected function setUp(): void
	{
		parent::setUp();
		// Imagick reads the metadata of the resized originals.
		if (!extension_loaded('imagick')) {
			self::markTestSkipped('Imagick is needed.');
		}
		Configs::set('imagick', true);
		Configs::set('has_exiftool', 1);
		Configs::set('exiftool_path', '');
	}

	protected function tearDown(): void
	{
		Configs::set('imagick', true);
		Configs::set('has_exiftool', 1);
		Configs::set('exiftool_path', '');
		parent::tearDown();
	}

	private static function requireExiftool(): void
	{
		if (!is_executable(self::EXIFTOOL_PATH)) {
			self::markTestSkipped('exiftool is needed.');
		}
	}

	private function resize(Photo $photo): ResizeStatus
	{
		$settings = new ResizeSettings(enabled: true, existing_enabled: true, max_long_edge: 200, max_short_edge: 150, update_checksum: false);

		return resolve(ResizeOriginal::class)->do($photo, $settings)->status;
	}

	/**
	 * @return array<string,string>
	 */
	private function exifOfOriginal(Photo $photo): array
	{
		$path = $this->originalPath($photo->fresh('size_variants')->size_variants->getOriginal());

		return new \Imagick($path)->getImageProperties('exif:*');
	}

	public function testImagickKeepsExifWithNewPixelSize(): void
	{
		self::requireExiftool();
		$photo = $this->uploadPhotoModel(TestConstants::SAMPLE_FILE_NIGHT_IMAGE);

		self::assertSame(ResizeStatus::RESIZED, $this->resize($photo));

		$exif = $this->exifOfOriginal($photo);
		self::assertSame('Canon', $exif['exif:Make'] ?? null);
		self::assertSame('Canon EOS R', $exif['exif:Model'] ?? null);
		self::assertSame('200', $exif['exif:ExifImageWidth'] ?? $exif['exif:PixelXDimension'] ?? null);
		self::assertSame('133', $exif['exif:ExifImageLength'] ?? $exif['exif:PixelYDimension'] ?? null);
	}

	public function testImagickKeepsRotatedImageUpright(): void
	{
		self::requireExiftool();
		$photo = $this->uploadPhotoModel('tests/Samples/orientation-90.jpg');

		self::assertSame(ResizeStatus::RESIZED, $this->resize($photo));

		$original = $photo->fresh('size_variants')->size_variants->getOriginal();
		self::assertGreaterThan($original->height, $original->width);
		$image = new \Imagick($this->originalPath($original));
		self::assertSame([$original->width, $original->height], [$image->getImageWidth(), $image->getImageHeight()]);
		self::assertSame('1', $image->getImageProperties('exif:Orientation')['exif:Orientation'] ?? '1');
	}

	public function testGdWithExiftoolKeepsExif(): void
	{
		self::requireExiftool();
		Configs::set('imagick', false);
		$photo = $this->uploadPhotoModel(TestConstants::SAMPLE_FILE_NIGHT_IMAGE);

		self::assertSame(ResizeStatus::RESIZED, $this->resize($photo));

		$exif = $this->exifOfOriginal($photo);
		self::assertSame('Canon', $exif['exif:Make'] ?? null);
		self::assertSame('200', $exif['exif:ExifImageWidth'] ?? $exif['exif:PixelXDimension'] ?? null);
	}

	public function testGdWithoutExiftoolDropsExifAndWarns(): void
	{
		// Runs without exiftool on the host: the upload must not call it either.
		Configs::set('imagick', false);
		Configs::set('has_exiftool', 0);
		$photo = $this->uploadPhotoModel(TestConstants::SAMPLE_FILE_NIGHT_IMAGE);
		Log::spy();
		Log::shouldReceive('channel')->andReturnSelf();

		self::assertSame(ResizeStatus::RESIZED, $this->resize($photo));

		Log::shouldHaveReceived('warning')->withArgs(fn (string $message): bool => str_contains($message, 'dropped the metadata'))->once();
		self::assertArrayNotHasKey('exif:Make', $this->exifOfOriginal($photo));
	}

	public function testExiftoolFailureIsLoggedAndTheResizeKept(): void
	{
		self::requireExiftool();
		$photo = $this->uploadPhotoModel(TestConstants::SAMPLE_FILE_NIGHT_IMAGE);
		Configs::set('exiftool_path', '/bin/false');
		Log::spy();
		Log::shouldReceive('channel')->andReturnSelf();

		self::assertSame(ResizeStatus::RESIZED, $this->resize($photo));

		Log::shouldHaveReceived('warning')->withArgs(fn (string $message): bool => str_contains($message, 'exiftool could not copy'))->once();

		self::assertSame(200, $photo->fresh('size_variants')->size_variants->getOriginal()->width);
	}
}
