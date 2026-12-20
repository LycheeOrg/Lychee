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
use App\Image\Files\NativeLocalFile;
use App\Image\Handlers\GdHandler;
use App\Models\Configs;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\AbstractTestCase;
use Tests\Constants\TestConstants;

/**
 * GD refuses to decode an image larger than `gd_max_megapixels`.
 */
class GdHandlerMaxPixelsTest extends AbstractTestCase
{
	use DatabaseTransactions;

	public function testMaxPixelsFollowsSetting(): void
	{
		Configs::set('gd_max_megapixels', 42);

		self::assertSame(42_000_000, GdHandler::maxPixels());
	}

	public function testImageAboveLimitIsRefused(): void
	{
		// The night sample is 6720 × 4480, slightly above 30 megapixels.
		Configs::set('gd_max_megapixels', 30);

		$this->assertThrows(
			fn () => new GdHandler()->load(new NativeLocalFile(base_path(TestConstants::SAMPLE_FILE_NIGHT_IMAGE))),
			MediaFileUnsupportedException::class,
			'Image dimensions exceed the supported maximum'
		);
	}

	public function testImageBelowLimitIsDecoded(): void
	{
		Configs::set('gd_max_megapixels', 1);

		$handler = new GdHandler();
		$handler->load(new NativeLocalFile(base_path(TestConstants::SAMPLE_FILE_PNG)));

		self::assertSame(400, $handler->getDimensions()->width);
	}
}
