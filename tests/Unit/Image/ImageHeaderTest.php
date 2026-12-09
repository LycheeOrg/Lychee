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

namespace Tests\Unit\Image;

use App\Image\ImageHeader;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\AbstractTestCase;
use Tests\Constants\TestConstants;

/**
 * Feature 126: animation and transparency read from the header of a PNG or
 * WebP file, without decoding it (FR-126-02; S-126-22, S-126-23).
 */
class ImageHeaderTest extends AbstractTestCase
{
	private const PNG_SIGNATURE = "\x89PNG\r\n\x1a\n";

	private static function chunk(string $type, string $data = ''): string
	{
		return pack('N', strlen($data)) . $type . $data . pack('N', crc32($type . $data));
	}

	/**
	 * IHDR of a 400 × 300 image, 8 bits per sample, with the given colour type.
	 */
	private static function ihdr(int $colour_type): string
	{
		return self::chunk('IHDR', pack('NNCCCCC', 400, 300, 8, $colour_type, 0, 0, 0));
	}

	private static function png(string ...$chunks): string
	{
		return self::PNG_SIGNATURE . implode('', $chunks);
	}

	/**
	 * RIFF/WEBP container whose first chunk is `$fourcc` with `$payload`.
	 */
	private static function webp(string $fourcc, string $payload): string
	{
		$chunk = $fourcc . pack('V', strlen($payload)) . $payload;

		return 'RIFF' . pack('V', 4 + strlen($chunk)) . 'WEBP' . $chunk;
	}

	/**
	 * @return resource
	 */
	private static function stream(string $bytes)
	{
		$stream = fopen('php://memory', 'r+');
		fwrite($stream, $bytes);
		rewind($stream);

		return $stream;
	}

	/**
	 * @return array<string,array{string,bool,bool}>
	 */
	public static function headerProvider(): array
	{
		$idat = self::chunk('IDAT', 'x');
		$iend = self::chunk('IEND');
		// VP8L: signature 0x2f, then 14 bits width-1, 14 bits height-1, 1 bit alpha, 3 bits version.
		$vp8l = fn (bool $alpha): string => "\x2f" . pack('V', 399 | (299 << 14) | ($alpha ? 1 << 28 : 0));
		// VP8X: flags byte, 3 reserved bytes, 24-bit canvas width-1 and height-1.
		$vp8x = fn (int $flags): string => chr($flags) . "\0\0\0\x8f\x01\0\x2b\x01\0";

		return [
			'still RGB PNG' => [self::png(self::ihdr(2), $idat, $iend), false, false],
			'RGBA PNG' => [self::png(self::ihdr(6), $idat, $iend), false, true],
			'grey and alpha PNG' => [self::png(self::ihdr(4), $idat, $iend), false, true],
			'palette PNG with tRNS' => [self::png(self::ihdr(3), self::chunk('PLTE', "\0\0\0"), self::chunk('tRNS', "\0"), $idat, $iend), false, true],
			'animated PNG' => [self::png(self::ihdr(2), self::chunk('acTL', pack('NN', 2, 0)), $idat, $iend), true, false],
			'acTL after the first IDAT is not an animation' => [self::png(self::ihdr(2), $idat, self::chunk('acTL', pack('NN', 2, 0)), $iend), false, false],
			'truncated PNG' => [self::PNG_SIGNATURE . substr(self::ihdr(6), 0, 6), false, false],
			'PNG chunk length past the end' => [self::PNG_SIGNATURE . pack('N', 0x7FFFFFFF) . 'tEXt', false, false],
			'lossy WebP' => [self::webp('VP8 ', str_repeat("\0", 10)), false, false],
			'lossless WebP' => [self::webp('VP8L', $vp8l(false)), false, false],
			'lossless WebP with alpha' => [self::webp('VP8L', $vp8l(true)), false, true],
			'extended WebP' => [self::webp('VP8X', $vp8x(0x00)), false, false],
			'extended WebP with alpha' => [self::webp('VP8X', $vp8x(0x10)), false, true],
			'animated WebP' => [self::webp('VP8X', $vp8x(0x02)), true, false],
			'animated WebP with alpha' => [self::webp('VP8X', $vp8x(0x12)), true, true],
			'truncated WebP' => ['RIFF' . pack('V', 4) . 'WEBP', false, false],
			'JPEG' => ["\xFF\xD8\xFF\xE0" . str_repeat("\0", 40), false, false],
			'empty' => ['', false, false],
		];
	}

	#[DataProvider('headerProvider')]
	public function testRead(string $bytes, bool $animated, bool $alpha): void
	{
		$header = ImageHeader::read(self::stream($bytes));

		self::assertSame($animated, $header->animated, 'animated');
		self::assertSame($alpha, $header->alpha, 'alpha');
	}

	public function testReadRestoresTheStreamPosition(): void
	{
		$bytes = 'skip' . self::png(self::ihdr(6), self::chunk('IDAT', 'x'));
		$stream = self::stream($bytes);
		fseek($stream, 4);

		self::assertTrue(ImageHeader::read($stream)->alpha);
		self::assertSame(4, ftell($stream));
	}

	public function testSamplesAreStillAndOpaque(): void
	{
		foreach ([TestConstants::SAMPLE_FILE_PNG, TestConstants::SAMPLE_FILE_WEBP, TestConstants::SAMPLE_FILE_NIGHT_IMAGE] as $sample) {
			$header = ImageHeader::ofFile(base_path($sample));
			self::assertFalse($header->animated, $sample);
			self::assertFalse($header->alpha, $sample);
		}
	}
}
