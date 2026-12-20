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

namespace Tests\ImageProcessing\Image;

use App\Image\Files\NativeLocalFile;
use App\Image\Files\TemporaryLocalFile;
use App\Image\Handlers\GdHandler;
use App\Image\Handlers\ImagickHandler;
use App\Models\Configs;
use Tests\Constants\TestConstants;
use Tests\Feature_v2\Base\BaseApiWithDataTest;

/**
 * Feature 126 (FR-126-03, S-126-16): saving with `keep_metadata` keeps EXIF,
 * IPTC, XMP and ICC with Imagick and leaves the image upright (orientation 1).
 * The default save still strips metadata.
 */
class KeepMetadataSaveTest extends BaseApiWithDataTest
{
	protected function tearDown(): void
	{
		Configs::set('lossless_optimization', false);
		parent::tearDown();
	}

	private function requireImagick(): void
	{
		if (!extension_loaded('imagick')) {
			self::markTestSkipped('Imagick is not available.');
		}
	}

	/**
	 * @return array<string,string>
	 */
	private static function exif(string $path): array
	{
		return new \Imagick($path)->getImageProperties('exif:*');
	}

	public function testImagickKeepsExifAndIcc(): void
	{
		$this->requireImagick();
		$handler = new ImagickHandler();
		$handler->load(new NativeLocalFile(base_path(TestConstants::SAMPLE_FILE_NIGHT_IMAGE)));
		$target = new TemporaryLocalFile('.jpg');

		try {
			$handler->save($target, false, true);
			$exif = self::exif($target->getRealPath());
			self::assertSame('Canon', $exif['exif:Make'] ?? null);
			self::assertSame('Canon EOS R', $exif['exif:Model'] ?? null);
			self::assertSame('2019:06:01 01:28:25', $exif['exif:DateTimeOriginal'] ?? null);
			self::assertArrayHasKey('icc', new \Imagick($target->getRealPath())->getImageProfiles('icc', true));
		} finally {
			$target->delete();
		}
	}

	public function testImagickKeepsImageUpright(): void
	{
		$this->requireImagick();
		$handler = new ImagickHandler();
		$handler->load(new NativeLocalFile(base_path('tests/Samples/orientation-90.jpg')));
		$target = new TemporaryLocalFile('.jpg');

		try {
			$handler->save($target, false, true);
			$image = new \Imagick($target->getRealPath());
			self::assertSame(2016, $image->getImageWidth());
			self::assertSame(1512, $image->getImageHeight());
			self::assertContains($image->getImageOrientation(), [\Imagick::ORIENTATION_TOPLEFT, \Imagick::ORIENTATION_UNDEFINED]);
		} finally {
			$target->delete();
		}
	}

	public function testImagickDefaultSaveStillStrips(): void
	{
		$this->requireImagick();
		$handler = new ImagickHandler();
		$handler->load(new NativeLocalFile(base_path(TestConstants::SAMPLE_FILE_NIGHT_IMAGE)));
		$target = new TemporaryLocalFile('.jpg');

		try {
			$handler->save($target);
			self::assertArrayNotHasKey('exif:Make', self::exif($target->getRealPath()));
		} finally {
			$target->delete();
		}
	}

	public function testKeepMetadataSkipsLosslessOptimization(): void
	{
		$this->requireImagick();
		Configs::set('lossless_optimization', true);
		$handler = new ImagickHandler();
		$handler->load(new NativeLocalFile(base_path(TestConstants::SAMPLE_FILE_NIGHT_IMAGE)));
		$target = new TemporaryLocalFile('.jpg');

		try {
			$handler->save($target, false, true);
			self::assertSame('Canon', self::exif($target->getRealPath())['exif:Make'] ?? null);
		} finally {
			$target->delete();
		}
	}

	public function testGdAcceptsKeepMetadata(): void
	{
		$handler = new GdHandler();
		$handler->load(new NativeLocalFile(base_path(TestConstants::SAMPLE_FILE_NIGHT_IMAGE)));
		$target = new TemporaryLocalFile('.jpg');

		try {
			$stat = $handler->save($target, true, true);
			self::assertNotNull($stat);
			self::assertGreaterThan(0, $stat->bytes);
		} finally {
			$target->delete();
		}
	}
}
