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
use App\Image\Files\TemporaryLocalFile;
use App\Image\Handlers\ImagickHandler;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use PHPUnit\Framework\Attributes\DataProvider;
use function Safe\file_get_contents;
use function Safe\file_put_contents;
use Tests\AbstractTestCase;
use Tests\Constants\TestConstants;
use Tests\Traits\RequiresImageHandler;

/**
 * PDF files take the PDF path (header and page-size checks) whatever the case of their extension.
 */
class ImagickHandlerPdfTest extends AbstractTestCase
{
	use DatabaseTransactions;
	use RequiresImageHandler;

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
	public static function pdfExtensionProvider(): array
	{
		return [
			'lower case' => ['.pdf'],
			'upper case' => ['.PDF'],
		];
	}

	#[DataProvider('pdfExtensionProvider')]
	public function testPdfIsLoaded(string $extension): void
	{
		$source = $this->copyToTemporaryFile(TestConstants::SAMPLE_FILE_PDF, $extension);

		try {
			$handler = new ImagickHandler();
			$handler->load($source);

			self::assertGreaterThan(0, $handler->getDimensions()->width);
		} finally {
			$source->delete();
		}
	}

	#[DataProvider('pdfExtensionProvider')]
	public function testOversizedPdfIsRejected(string $extension): void
	{
		$source = $this->copyToTemporaryFile(TestConstants::SAMPLE_FILE_PDF_OVERSIZED_MEDIABOX, $extension);

		self::assertLoadRejected($source, 'exceeds the maximum supported dimension');
	}

	#[DataProvider('pdfExtensionProvider')]
	public function testNonPdfContentIsRejected(string $extension): void
	{
		$source = $this->copyToTemporaryFile(TestConstants::SAMPLE_FILE_PNG, $extension);

		self::assertLoadRejected($source, 'File content does not match the PDF format');
	}

	private static function assertLoadRejected(TemporaryLocalFile $source, string $message): void
	{
		try {
			(new ImagickHandler())->load($source);
			self::fail('The PDF must be rejected');
		} catch (MediaFileUnsupportedException $e) {
			self::assertStringContainsString($message, $e->getMessage());
		} finally {
			$source->delete();
		}
	}

	private function copyToTemporaryFile(string $sample, string $extension): TemporaryLocalFile
	{
		$file = new TemporaryLocalFile($extension);
		file_put_contents($file->getRealPath(), file_get_contents(base_path($sample)));

		return $file;
	}
}
