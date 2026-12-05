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
use Tests\AbstractTestCase;

class ImagickInputGuardTest extends AbstractTestCase
{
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
		];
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
