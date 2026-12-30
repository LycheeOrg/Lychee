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

use App\Exceptions\MediaFileUnsupportedException;
use App\Image\Handlers\ImagickInputGuard;
use PHPUnit\Framework\Attributes\DataProvider;
use function Safe\file_get_contents;
use Tests\AbstractTestCase;
use Tests\Constants\TestConstants;

class ImagickInputGuardTest extends AbstractTestCase
{
	/** Uncompressed size field of an LZMA stream whose size is not known (end marker). */
	private const string LZMA_UNKNOWN_SIZE = "\xFF\xFF\xFF\xFF\xFF\xFF\xFF\xFF";

	/**
	 * Builds an ISO BMFF `ftyp` box of the given total size (HEIC brand).
	 */
	private static function ftypBox(int $size): string
	{
		$box = pack('N', $size) . 'ftypheic' . "\0\0\0\0";

		return str_pad($box . 'mif1heicmiaf', $size, 'MiHB');
	}

	/**
	 * @return array<string,array{0:string}>
	 */
	public static function binaryHeadProvider(): array
	{
		return [
			'HEIC, 24 byte ftyp' => [self::ftypBox(24)],
			'HEIC, 60 byte ftyp (size byte is "<")' => [self::ftypBox(60)],
			'HEIC, 64 byte ftyp (size byte is "@")' => [self::ftypBox(64)],
			'JPEG' => ["\xFF\xD8\xFF\xE0\0\x10JFIF\0"],
			'PNG' => ["\x89PNG\r\n\x1A\n"],
			'TIFF' => ["II*\0\x08\0\0\0"],
			'GIF' => ['GIF89a'],
			'WebP' => ["RIFF\x24\0\0\0WEBPVP8 "],
			'PSD' => ["8BPS\0\x01"],
			'zip container (ORA, XPS)' => ["PK\x03\x04\x14\0\0\0"],
		];
	}

	/**
	 * Heads as written by the compression tools.
	 *
	 * @return array<string,array{0:string}>
	 */
	public static function compressedHeadProvider(): array
	{
		return [
			'gzip' => ["\x1F\x8B\x08\x08\xF5\x62\x35\x6B"],
			'gzip, any method byte' => ["\x1F\x8B"],
			'bzip2' => ['BZh91AY&SY'],
			'Unix compress' => ["\x1F\x9D\x90"],
			'xz' => ["\xFD7zXZ\0\0\x04"],
			'lzma' => ["\x5D\0\0\x80\0" . self::LZMA_UNKNOWN_SIZE . "\0"],
			'lzma, lc=4' => ["\x5E\0\0\x80\0" . self::LZMA_UNKNOWN_SIZE . "\0"],
			'lzma, lc=0 lp=4 pb=0' => ["\x24\0\0\x80\0" . self::LZMA_UNKNOWN_SIZE . "\0"],
			'lzma, lc=4 pb=4' => ["\xB8\0\0\x80\0" . self::LZMA_UNKNOWN_SIZE . "\0"],
			'lzma, 4 KiB dictionary' => ["\x5D\0\x10\0\0" . self::LZMA_UNKNOWN_SIZE . "\0"],
			'lzma, 3 MiB dictionary' => ["\x5D\0\0\x30\0" . self::LZMA_UNKNOWN_SIZE . "\0"],
			'lzma, known size (LZMA SDK)' => ["\x5D\0\0\x80\0\x6E\0\0\0\0\0\0\0\0"],
			'Zstandard' => ["\x28\xB5\x2F\xFD\x24\x6E"],
			'LZ4' => ["\x04\x22\x4D\x18\x64\x40"],
			'lzip' => ["LZIP\x01\x0C"],
			'lzop' => ["\x89LZO\0\r\n\x1A\n"],
		];
	}

	#[DataProvider('compressedHeadProvider')]
	public function testCompressedHeadIsRejected(string $head): void
	{
		self::assertRejected(fn () => ImagickInputGuard::assertHead($head), 'File content is compressed');
	}

	/**
	 * LZMA headers with one field that no LZMA stream has.
	 *
	 * @return array<string,array{0:string}>
	 */
	public static function lzmaLookalikeHeadProvider(): array
	{
		return [
			'properties byte above 224' => ["\xE1\0\0\x80\0" . self::LZMA_UNKNOWN_SIZE . "\0"],
			'dictionary size neither 2^n nor 2^n + 2^(n-1)' => ["\x5D\x01\0\x80\0" . self::LZMA_UNKNOWN_SIZE . "\0"],
			'known size of 256 GiB' => ["\x5D\0\0\x80\0\0\0\0\0\x40\0\0\0\0"],
			'first range coder byte is not NUL' => ["\x5D\0\0\x80\0" . self::LZMA_UNKNOWN_SIZE . "\x01"],
			'no range coder byte' => ["\x5D\0\0\x80\0" . self::LZMA_UNKNOWN_SIZE],
		];
	}

	#[DataProvider('lzmaLookalikeHeadProvider')]
	public function testLzmaLookalikeHeadIsAccepted(string $head): void
	{
		ImagickInputGuard::assertHead($head);
		$this->expectNotToPerformAssertions();
	}

	/**
	 * @return array<string,array{0:string}>
	 */
	public static function sampleImageProvider(): array
	{
		return [
			'GIF' => [TestConstants::SAMPLE_FILE_GIF],
			'HEIC' => [TestConstants::SAMPLE_FILE_HEIC],
			'JPEG' => [TestConstants::SAMPLE_FILE_NIGHT_IMAGE],
			'JPEG XL' => [TestConstants::SAMPLE_FILE_JXL],
			'PNG' => [TestConstants::SAMPLE_FILE_PNG],
			'TIFF' => [TestConstants::SAMPLE_FILE_TIFF],
			'WebP' => [TestConstants::SAMPLE_FILE_WEBP],
			'XCF' => [TestConstants::SAMPLE_FILE_XCF],
		];
	}

	/**
	 * The LZMA header has no magic bytes: real images must not pass for one.
	 */
	#[DataProvider('sampleImageProvider')]
	public function testSampleImageIsAccepted(string $sample): void
	{
		ImagickInputGuard::assertHead(file_get_contents(base_path($sample), false, null, 0, ImagickInputGuard::HEAD_LENGTH));
		$this->expectNotToPerformAssertions();
	}

	#[DataProvider('binaryHeadProvider')]
	public function testBinaryHeadIsAccepted(string $head): void
	{
		ImagickInputGuard::assertHead($head);
		$this->expectNotToPerformAssertions();
	}

	/**
	 * @return array<string,array{0:string}>
	 */
	public static function forbiddenHeadProvider(): array
	{
		return [
			'SVG' => ['<svg xmlns="http://www.w3.org/2000/svg"/>'],
			'SVG, XML prolog' => ['<?xml version="1.0"?><svg/>'],
			'SVG, upper case' => ['<SVG/>'],
			'SVG, leading whitespace' => [" \t\r\n<svg/>"],
			'SVG, leading BOM' => ["\xEF\xBB\xBF<svg/>"],
			'SVG, leading NUL bytes' => ["\0\0\0<svg/>"],
			'ftyp at offset 4 without NUL size prefix' => ["<\0\0\0ftypheic"],
			'PostScript' => ['%!PS-Adobe-3.0'],
			'PDF' => ['%PDF-1.7'],
			'MVG' => ['push graphic-context'],
			'MVG, viewbox' => ['viewbox 0 0 1 1'],
			'file list' => ['@/etc/passwd'],
			'URL' => ['https://example.com/a.png'],
			'MSL' => ['msl:/tmp/a.msl'],
		];
	}

	#[DataProvider('forbiddenHeadProvider')]
	public function testTextHeadIsRejected(string $head): void
	{
		self::assertRejected(fn () => ImagickInputGuard::assertHead($head), 'File content is not a supported image format');
	}

	/**
	 * @return array<string,array{0:string}>
	 */
	public static function pdfHeadProvider(): array
	{
		return [
			'plain' => ['%PDF-1.7'],
			'leading whitespace' => ["\r\n%PDF-1.4"],
		];
	}

	#[DataProvider('pdfHeadProvider')]
	public function testPdfHeadIsAcceptedOnPdfPath(string $head): void
	{
		ImagickInputGuard::assertHead($head, true);
		$this->expectNotToPerformAssertions();
	}

	/**
	 * @return array<string,array{0:string}>
	 */
	public static function nonPdfHeadProvider(): array
	{
		return [
			'HEIC, 60 byte ftyp' => [self::ftypBox(60)],
			'SVG' => ['<svg/>'],
			'PostScript' => ['%!PS-Adobe-3.0'],
		];
	}

	#[DataProvider('nonPdfHeadProvider')]
	public function testNonPdfHeadIsRejectedOnPdfPath(string $head): void
	{
		self::assertRejected(fn () => ImagickInputGuard::assertHead($head, true), 'File content does not match the PDF format');
	}

	private static function assertRejected(\Closure $assert_head, string $message): void
	{
		try {
			$assert_head();
			self::fail('The head must be rejected');
		} catch (MediaFileUnsupportedException $e) {
			self::assertSame($message, $e->getMessage());
		}
	}
}
