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

namespace Tests\Unit\Metadata;

use App\DTO\ImageDimension;
use App\Exceptions\ExternalComponentFailedException;
use App\Image\Files\NativeLocalFile;
use App\Image\Files\TemporaryLocalFile;
use App\Metadata\TagCopier;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;
use Tests\AbstractTestCase;
use Tests\Constants\TestConstants;

/**
 * Feature 126 (FR-126-03, S-126-16): exiftool copies the metadata of the old
 * original into the resized file, with orientation 1 and the new pixel size.
 */
class TagCopierTest extends AbstractTestCase
{
	private const EXIFTOOL_PATH = '/usr/bin/exiftool';

	public function testArguments(): void
	{
		Process::fake();
		$from = new NativeLocalFile(base_path(TestConstants::SAMPLE_FILE_NIGHT_IMAGE));
		$to = new NativeLocalFile(__FILE__);

		new TagCopier()->copy($from, $to, new ImageDimension(3240, 2160), self::EXIFTOOL_PATH);

		Process::assertRan(function (PendingProcess $process) use ($from): bool {
			$command = $process->command;
			self::assertIsArray($command);
			self::assertSame([
				self::EXIFTOOL_PATH,
				'-api',
				'IgnoreGroups=JSON',
				'-overwrite_original',
				'-TagsFromFile',
				$from->getRealPath(),
				'-all:all',
				'-ICC_Profile',
				'-Orientation#=1',
				'-ExifImageWidth=3240',
				'-ExifImageHeight=2160',
				__FILE__,
			], $command);

			return true;
		});
	}

	public function testEmptyPathResolvesThroughPath(): void
	{
		Process::fake();
		$file = new NativeLocalFile(__FILE__);

		new TagCopier()->copy($file, $file, new ImageDimension(10, 10), '');

		Process::assertRan(fn (PendingProcess $process): bool => is_array($process->command) && $process->command[0] === 'exiftool');
	}

	public function testFailureThrows(): void
	{
		Process::fake(['*' => Process::result(output: '', errorOutput: 'bad file', exitCode: 1)]);
		$file = new NativeLocalFile(__FILE__);

		$this->expectException(ExternalComponentFailedException::class);
		new TagCopier()->copy($file, $file, new ImageDimension(10, 10), self::EXIFTOOL_PATH);
	}

	public function testRealCopy(): void
	{
		if (!is_executable(self::EXIFTOOL_PATH)) {
			self::markTestSkipped('exiftool is not available.');
		}
		$from = new NativeLocalFile(base_path('tests/Samples/orientation-90.jpg'));
		$to = new TemporaryLocalFile('.jpg');

		try {
			// A metadata-free JPEG, as GD writes it.
			$image = new \Imagick(base_path(TestConstants::SAMPLE_FILE_NIGHT_IMAGE));
			$image->stripImage();
			$image->scaleImage(200, 0);
			$image->writeImage($to->getRealPath());
			self::assertSame([], new \Imagick($to->getRealPath())->getImageProperties('exif:*'));

			new TagCopier()->copy($from, $to, new ImageDimension(200, 133), self::EXIFTOOL_PATH);

			$copied = new \Imagick($to->getRealPath());
			$exif = $copied->getImageProperties('exif:*');
			self::assertSame('1', $exif['exif:Orientation'] ?? null);
			self::assertSame('200', $exif['exif:ExifImageWidth'] ?? $exif['exif:PixelXDimension'] ?? null);
			self::assertSame('133', $exif['exif:ExifImageLength'] ?? $exif['exif:PixelYDimension'] ?? null);
			self::assertArrayHasKey('icc', $copied->getImageProfiles('icc', true));
		} finally {
			$to->delete();
		}
	}
}
