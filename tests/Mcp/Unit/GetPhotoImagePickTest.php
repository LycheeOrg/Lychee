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

namespace Tests\Mcp\Unit;

use App\Enum\SizeVariantType;
use App\Mcp\Tools\GetPhotoImageTool;
use App\Models\SizeVariant;
use Tests\AbstractTestCase;

/**
 * Feature 125 (FR-125-07): size fallback order of `get_photo_image`.
 */
class GetPhotoImagePickTest extends AbstractTestCase
{
	/**
	 * @param SizeVariantType[] $available
	 */
	private function picked(string $size, array $available): ?SizeVariantType
	{
		$find = function (SizeVariantType $type) use ($available): ?SizeVariant {
			if (!in_array($type, $available, true)) {
				return null;
			}
			$variant = new SizeVariant();
			$variant->type = $type;

			return $variant;
		};

		return GetPhotoImageTool::pick($find, $size)?->type;
	}

	public function testRequestedSizeWins(): void
	{
		self::assertSame(SizeVariantType::SMALL, $this->picked('small', [SizeVariantType::THUMB, SizeVariantType::SMALL, SizeVariantType::MEDIUM]));
	}

	public function testLargerSizesComeBeforeSmallerOnes(): void
	{
		self::assertSame(SizeVariantType::MEDIUM, $this->picked('thumb2x', [SizeVariantType::THUMB, SizeVariantType::MEDIUM]));
	}

	public function testSmallerSizesAreTheLastResort(): void
	{
		self::assertSame(SizeVariantType::SMALL2X, $this->picked('medium', [SizeVariantType::THUMB, SizeVariantType::SMALL2X]));
	}

	public function testNothingUpToMedium(): void
	{
		self::assertNull($this->picked('thumb2x', [SizeVariantType::ORIGINAL, SizeVariantType::MEDIUM2X]));
	}
}
