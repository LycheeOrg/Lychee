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

use App\DTO\ImageDimension;
use App\Image\ResizeTarget;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\AbstractTestCase;

/**
 * Feature 126: scale factor rule of the long and short edge limits
 * (FR-126-02, Q-126-09 C, Q-126-11 A; S-126-02, S-126-04).
 */
class ResizeTargetTest extends AbstractTestCase
{
	/**
	 * @return array<string,array{int,int,int,int,?int,?int}>
	 */
	public static function targetProvider(): array
	{
		return [
			'landscape 3:2, both limits' => [6000, 4000, 3840, 2160, 3240, 2160],
			'portrait 2:3, both limits' => [4000, 6000, 3840, 2160, 2160, 3240],
			'panorama, long limit wins' => [12000, 2000, 3840, 2160, 3840, 640],
			'long limit only' => [6000, 4000, 3840, 0, 3840, 2560],
			'short limit only, portrait' => [1500, 6000, 0, 1000, 1000, 4000],
			'short limit only, panorama untouched' => [4000, 800, 0, 1000, null, null],
			'both limits zero' => [6000, 4000, 0, 0, null, null],
			'within limits' => [2000, 1500, 3840, 2160, null, null],
			'exactly at the limits' => [3840, 2160, 3840, 2160, null, null],
			'one pixel over the long limit' => [3841, 2000, 3840, 2160, 3840, 1999],
			'one pixel over the short limit' => [3000, 2161, 3840, 2160, 2999, 2160],
			'one pixel over both limits, short limit wins' => [3841, 2161, 3840, 2160, 3839, 2160],
			'negative limits mean no limit' => [6000, 4000, -1, -1, null, null],
			'negative long limit, short limit applies' => [6000, 4000, -1, 2000, 3000, 2000],
			'square' => [5000, 5000, 3840, 2160, 2160, 2160],
			'never below one pixel' => [10000, 3, 100, 0, 100, 1],
		];
	}

	#[DataProvider('targetProvider')]
	public function testCompute(int $width, int $height, int $long, int $short, ?int $expected_width, ?int $expected_height): void
	{
		$target = ResizeTarget::compute(new ImageDimension($width, $height), $long, $short);

		if ($expected_width === null) {
			self::assertNull($target);

			return;
		}

		self::assertNotNull($target);
		self::assertSame($expected_width, $target->width);
		self::assertSame($expected_height, $target->height);
	}

	public function testEmptyDimensionIsLeftAlone(): void
	{
		self::assertNull(ResizeTarget::compute(new ImageDimension(0, 0), 3840, 2160));
	}
}
