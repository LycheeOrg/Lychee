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

namespace Tests\Unit\Image\Handlers;

use App\DTO\ImageDimension;
use App\Image\Files\TemporaryLocalFile;
use App\Image\Handlers\GdHandler;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\AbstractTestCase;

/**
 * Feature 126 (FR-126-02, S-126-23): GD keeps the transparency of a PNG or
 * WebP when it scales it, on the direct copy and on the two-step copy used
 * for large reductions.
 */
class GdHandlerAlphaTest extends AbstractTestCase
{
	use DatabaseTransactions;

	/** @var TemporaryLocalFile[] */
	private array $files = [];

	protected function tearDown(): void
	{
		foreach ($this->files as $file) {
			$file->delete();
		}
		parent::tearDown();
	}

	private function file(string $extension): TemporaryLocalFile
	{
		$file = new TemporaryLocalFile($extension);
		$this->files[] = $file;

		return $file;
	}

	/**
	 * A 400 × 300 transparent image with an opaque red rectangle in its middle half.
	 */
	private function transparentImage(string $extension): TemporaryLocalFile
	{
		$image = imagecreatetruecolor(400, 300);
		imagealphablending($image, false);
		imagesavealpha($image, true);
		imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
		imagefilledrectangle($image, 100, 75, 300, 225, imagecolorallocate($image, 255, 0, 0));
		$file = $this->file($extension);
		match ($extension) {
			'.png' => imagepng($image, $file->getRealPath()),
			'.webp' => imagewebp($image, $file->getRealPath(), 90),
		};

		return $file;
	}

	private static function alphaAt(\GdImage $image, int $x, int $y): int
	{
		return (imagecolorat($image, $x, $y) >> 24) & 0x7F;
	}

	/**
	 * @return array<string,array{string,int}>
	 */
	public static function scaleProvider(): array
	{
		return [
			'PNG, direct copy' => ['.png', 200],
			'PNG, two-step copy' => ['.png', 40],
			'WebP, direct copy' => ['.webp', 200],
			'WebP, two-step copy' => ['.webp', 40],
		];
	}

	#[DataProvider('scaleProvider')]
	public function testScaleKeepsTransparency(string $extension, int $width): void
	{
		$handler = new GdHandler();
		$handler->load($this->transparentImage($extension));
		$target = $this->file($extension);

		$handler->cloneAndScale(new ImageDimension($width, 0))->save($target);

		$image = imagecreatefromstring(\Safe\file_get_contents($target->getRealPath()));
		$height = intdiv($width * 3, 4);
		self::assertSame([$width, $height], [imagesx($image), imagesy($image)]);
		// Lossy WebP may round the alpha of the transparent area.
		self::assertGreaterThanOrEqual(120, self::alphaAt($image, 0, 0), 'transparent corner');
		self::assertSame(0, self::alphaAt($image, intdiv($width, 2), intdiv($height, 2)), 'opaque centre');
	}
}
