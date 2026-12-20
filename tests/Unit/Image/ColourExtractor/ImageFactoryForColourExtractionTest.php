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

namespace Tests\Unit\Image\ColourExtractor;

use App\Exceptions\MediaFileUnsupportedException;
use App\Image\ColourExtractor\ImageFactoryForColourExtraction;
use App\Image\Files\FlysystemFile;
use App\Image\Handlers\GdHandler;
use App\Models\Configs;
use Farzai\ColorPalette\Contracts\ImageInterface;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Storage;
use function Safe\file_get_contents;
use Tests\AbstractTestCase;
use Tests\Constants\TestConstants;

/**
 * The GD decodes used for colour extraction must refuse excessive canvases
 * before decoding, like GdHandler::load() does.
 */
class ImageFactoryForColourExtractionTest extends AbstractTestCase
{
	use DatabaseTransactions;

	private const DIMENSIONS_REJECTED = 'Image dimensions exceed the supported maximum';

	private FilesystemAdapter $disk;

	protected function setUp(): void
	{
		parent::setUp();
		$this->disk = Storage::fake('colour-extraction');
	}

	public function testGdResourceRejectsExcessiveCanvas(): void
	{
		$file = $this->gifHeader(20000, 20000);

		$this->assertThrows(
			fn (): \GdImage => ImageFactoryForColourExtraction::createGdResourceFromFile($file),
			MediaFileUnsupportedException::class,
			self::DIMENSIONS_REJECTED
		);
	}

	public function testGdResourceRejectsCanvasJustAboveLimit(): void
	{
		$file = $this->gifHeader(15000, intdiv(GdHandler::maxPixels(), 15000) + 1);

		$this->assertThrows(
			fn (): \GdImage => ImageFactoryForColourExtraction::createGdResourceFromFile($file),
			MediaFileUnsupportedException::class,
			self::DIMENSIONS_REJECTED
		);
	}

	public function testGdResourceRejectsEmptyCanvas(): void
	{
		$file = $this->gifHeader(0, 0);

		$this->assertThrows(
			fn (): \GdImage => ImageFactoryForColourExtraction::createGdResourceFromFile($file),
			MediaFileUnsupportedException::class,
			self::DIMENSIONS_REJECTED
		);
	}

	public function testGdResourceAcceptsCanvasAtLimit(): void
	{
		// The canvas passes the size check, then decoding fails because the GIF has no image data.
		$file = $this->gifHeader(15000, intdiv(GdHandler::maxPixels(), 15000));

		$this->assertThrows(
			fn (): \GdImage => ImageFactoryForColourExtraction::createGdResourceFromFile($file),
			\InvalidArgumentException::class,
			'Failed to create GD image resource'
		);
	}

	public function testGdResourceFollowsConfiguredLimit(): void
	{
		Configs::set('gd_max_megapixels', 1);

		$this->assertThrows(
			fn (): \GdImage => ImageFactoryForColourExtraction::createGdResourceFromFile($this->gifHeader(1000, 1001)),
			MediaFileUnsupportedException::class,
			self::DIMENSIONS_REJECTED
		);

		// At the limit, the canvas passes the size check, then decoding fails because the GIF has no image data.
		$this->assertThrows(
			fn (): \GdImage => ImageFactoryForColourExtraction::createGdResourceFromFile($this->gifHeader(1000, 1000)),
			\InvalidArgumentException::class,
			'Failed to create GD image resource'
		);
	}

	public function testGdImageRejectsExcessiveCanvas(): void
	{
		$file = $this->gifHeader(20000, 20000);

		$this->assertThrows(
			fn (): ImageInterface => ImageFactoryForColourExtraction::createFromFile($file, 'gd'),
			MediaFileUnsupportedException::class,
			self::DIMENSIONS_REJECTED
		);
	}

	public function testGdResourceDecodesRegularImage(): void
	{
		$this->disk->put('sample.png', file_get_contents(base_path(TestConstants::SAMPLE_FILE_PNG)));

		$image = ImageFactoryForColourExtraction::createGdResourceFromFile(new FlysystemFile($this->disk, 'sample.png'));

		self::assertGreaterThan(0, imagesx($image));
		self::assertGreaterThan(0, imagesy($image));
	}

	/**
	 * A GIF made of a header and a trailer only: its declared canvas can be read without decoding anything.
	 */
	private function gifHeader(int $width, int $height): FlysystemFile
	{
		$this->disk->put('canvas.gif', 'GIF89a' . pack('vv', $width, $height) . "\x00\x00\x00\x3B");

		return new FlysystemFile($this->disk, 'canvas.gif');
	}
}
