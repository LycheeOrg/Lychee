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

use App\Enum\MediaKind;
use App\Services\Image\FileExtensionService;
use Tests\AbstractTestCase;

/**
 * Unit tests for the MediaKind enum (Feature 134, FR-134-02, FR-134-20, DO-134-08).
 */
class MediaKindTest extends AbstractTestCase
{
	public function testValues(): void
	{
		self::assertSame(['image', 'video', 'other'], array_map(fn (MediaKind $kind): string => $kind->value, MediaKind::cases()));
	}

	public function testOfAMimeType(): void
	{
		$service = resolve(FileExtensionService::class);

		self::assertSame(MediaKind::IMAGE, MediaKind::of('image/jpeg', $service));
		self::assertSame(MediaKind::VIDEO, MediaKind::of('video/mp4', $service));
		self::assertSame(MediaKind::OTHER, MediaKind::of('application/pdf', $service));
		self::assertSame(MediaKind::OTHER, MediaKind::of(null, $service));
	}
}
