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

namespace Tests\Unit\Assets;

use App\Assets\ProtectedPhoto;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Feature 121, FR-121-04 (protected predicate) and A.2 X1 (watermarked files).
 */
class ProtectedPhotoTest extends TestCase
{
	/**
	 * @return array<string,array{bool,bool,bool,bool}>
	 */
	public static function predicateCases(): array
	{
		return [
			'downgraded photo with medium' => [true, false, true, true],
			'full-photo access' => [false, false, true, false],
			'video' => [true, true, true, false],
			'no medium: the original is the display file' => [true, false, false, false],
		];
	}

	#[DataProvider('predicateCases')]
	public function testIsProtected(bool $should_downgrade, bool $is_video, bool $has_medium, bool $expected): void
	{
		self::assertSame($expected, ProtectedPhoto::isProtected($should_downgrade, $is_video, $has_medium));
	}

	public function testUnwatermarkedPathShowsTheStem(): void
	{
		$path = 'medium/ab/cd/0123456789abcdef0123456789ab.jpg';

		self::assertTrue(ProtectedPhoto::showsStem($path, $path));
	}

	public function testWatermarkSharingTheStemShowsIt(): void
	{
		self::assertTrue(ProtectedPhoto::showsStem(
			'medium/ab/cd/0123456789abcdef0123456789ab_wm.jpeg',
			'medium/ab/cd/0123456789abcdef0123456789ab.jpg',
		));
	}

	public function testWatermarkWithItsOwnRandomPathDoesNot(): void
	{
		self::assertFalse(ProtectedPhoto::showsStem(
			'medium/ef/01/fedcba9876543210fedcba987654_wm.jpeg',
			'medium/ab/cd/0123456789abcdef0123456789ab.jpg',
		));
	}

	public function testUnknownLayoutCountsAsShowingTheStem(): void
	{
		self::assertTrue(ProtectedPhoto::showsStem('medium/legacy-name.jpg', 'medium/ab/cd/0123456789abcdef0123456789ab.jpg'));
	}
}
