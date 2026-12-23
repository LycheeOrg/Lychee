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

namespace Tests\Unit\Enum;

use App\Enum\SizeVariantType;
use Tests\AbstractTestCase;

/**
 * Feature 137 (FR-137-01, DO-137-01): the live video is a size variant type.
 */
class SizeVariantTypeTest extends AbstractTestCase
{
	public function testLiveIsTheTenthType(): void
	{
		self::assertSame(9, SizeVariantType::LIVE->value);
		self::assertSame('live', SizeVariantType::LIVE->name());
		self::assertSame(__('gallery.live_video'), SizeVariantType::LIVE->localization());
		self::assertNotSame('gallery.live_video', SizeVariantType::LIVE->localization(), 'the label is translated');
	}

	public function testLiveHasNoFallback(): void
	{
		self::assertNull(SizeVariantType::LIVE->fallbackType());
	}

	public function testEveryTypeHasAName(): void
	{
		$names = array_map(fn (SizeVariantType $type): string => $type->name(), SizeVariantType::cases());

		self::assertCount(10, array_unique($names));
	}
}
