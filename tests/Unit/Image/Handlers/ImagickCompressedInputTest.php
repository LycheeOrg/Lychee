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

namespace Tests\Unit\Image\Handlers;

use App\Actions\Photo\Convert\RawToJpeg;
use App\Exceptions\CannotConvertMediaFileException;
use App\Exceptions\MediaFileUnsupportedException;
use App\Image\Files\TemporaryLocalFile;
use App\Image\Handlers\ImagickHandler;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use PHPUnit\Framework\Attributes\DataProvider;
use function Safe\base64_decode;
use function Safe\file_put_contents;
use function Safe\gzencode;
use Tests\AbstractTestCase;
use Tests\Traits\RequiresImageHandler;

/**
 * ImageMagick decompresses gzip and bzip2 files by itself and then picks the coder
 * from the decompressed content. A compressed SVG must therefore be refused on both
 * ways to ImageMagick: the RAW conversion and the image handler.
 */
class ImagickCompressedInputTest extends AbstractTestCase
{
	use DatabaseTransactions;
	use RequiresImageHandler;

	private const string SVG = '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20"><rect width="20" height="20" fill="red"/></svg>';

	/** {@see self::SVG} compressed with bzip2: the bz2 PHP extension is not always installed. */
	private const string SVG_BZIP2 = 'QlpoOTFBWSZTWTRu/f4AABUZgFAB2BcP593AIAB0EqjaQ9J6gGmho9Qaap6jyg8oA0AKdnNkOMAKRf7DO0xICg1gK/WSTsD5R7Y3FB6SOfhLYjETAXQkeZLV0q1MXdOB5jiwpZu0yCw/F3JFOFCQNG79/g==';

	protected function setUp(): void
	{
		parent::setUp();
		$this->setUpRequiresImagick();
	}

	protected function tearDown(): void
	{
		$this->tearDownRequiresImageHandler();
		parent::tearDown();
	}

	/**
	 * @return array<string,array{0:string}>
	 */
	public static function compressedSvgProvider(): array
	{
		return [
			'gzip' => [gzencode(self::SVG)],
			'bzip2' => [base64_decode(self::SVG_BZIP2, true)],
		];
	}

	#[DataProvider('compressedSvgProvider')]
	public function testRawConversionRefusesCompressedContent(string $content): void
	{
		$source = self::temporaryFile('.heic', $content);

		try {
			resolve(RawToJpeg::class)->handle($source)->delete();
			self::fail('The compressed file must be refused');
		} catch (CannotConvertMediaFileException $e) {
			self::assertInstanceOf(MediaFileUnsupportedException::class, $e->getPrevious());
			self::assertSame('File content is compressed', $e->getPrevious()->getMessage());
		} finally {
			$source->delete();
		}
	}

	#[DataProvider('compressedSvgProvider')]
	public function testImageHandlerRefusesCompressedContent(string $content): void
	{
		$source = self::temporaryFile('.nef', $content);

		try {
			(new ImagickHandler())->load($source);
			self::fail('The compressed file must be refused');
		} catch (MediaFileUnsupportedException $e) {
			self::assertSame('File content is compressed', $e->getMessage());
		} finally {
			$source->delete();
		}
	}

	private static function temporaryFile(string $extension, string $content): TemporaryLocalFile
	{
		$file = new TemporaryLocalFile($extension);
		file_put_contents($file->getRealPath(), $content);

		return $file;
	}
}
