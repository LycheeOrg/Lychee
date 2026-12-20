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

namespace Tests\Unit\Metadata;

use App\Image\Files\NativeLocalFile;
use App\Metadata\Extractor;
use Tests\AbstractTestCase;
use Tests\Constants\TestConstants;

/**
 * Feature 132, FR-132-01, S-132-03: the XMP rating, label and Lightroom
 * develop settings reach {@link Extractor}, sidecars included.
 */
class ExtractorXmpTest extends AbstractTestCase
{
	public function testReadsRatingLabelAndDevelopSettings(): void
	{
		$metadata = $this->extract(TestConstants::SAMPLE_FILE_XMP_LABEL);

		self::assertSame(4, $metadata->xmp_rating);
		self::assertSame('Red', $metadata->xmp_label);
		self::assertIsArray($metadata->lightroom_settings);
		self::assertSame('-0.61', $metadata->lightroom_settings['Exposure2012']);
		self::assertSame('11.0', $metadata->lightroom_settings['ProcessVersion']);
	}

	public function testRejectedPhotoWithoutDevelopSettings(): void
	{
		$metadata = $this->extract(TestConstants::SAMPLE_FILE_XMP_REJECTED);

		self::assertSame(-1, $metadata->xmp_rating);
		self::assertSame('Purple', $metadata->xmp_label);
		self::assertNull($metadata->lightroom_settings);
	}

	public function testFileWithoutXmp(): void
	{
		$metadata = $this->extract(TestConstants::SAMPLE_FILE_WITHOUT_EXIF);

		self::assertNull($metadata->xmp_rating);
		self::assertNull($metadata->xmp_label);
		self::assertNull($metadata->lightroom_settings);
	}

	/**
	 * `sidecar.xmp` next to `sidecar.jpg` wins over the XMP embedded in the
	 * image (rating 3, yellow, exposure -0.61): Q-132-06 A.
	 */
	public function testSidecarWinsOverEmbeddedXmp(): void
	{
		$metadata = $this->extract(TestConstants::SAMPLE_FILE_XMP_SIDECAR_IMAGE);

		self::assertSame(2, $metadata->xmp_rating);
		self::assertSame('Blue', $metadata->xmp_label);
		self::assertIsArray($metadata->lightroom_settings);
		self::assertSame('+1.50', $metadata->lightroom_settings['Exposure2012']);
	}

	private function extract(string $path): Extractor
	{
		return Extractor::createFromFile(new NativeLocalFile(base_path($path)), 0);
	}
}
