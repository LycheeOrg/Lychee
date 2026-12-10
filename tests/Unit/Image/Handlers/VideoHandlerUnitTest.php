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

use App\Image\Handlers\VideoHandler;
use App\Models\Configs;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\AbstractTestCase;

class VideoHandlerUnitTest extends AbstractTestCase
{
	use DatabaseTransactions;

	public function testMiddleModeUsesHalfOfDuration(): void
	{
		Configs::set('video_thumbnail_frame_mode', 'middle');

		self::assertEqualsWithDelta(5.0, VideoHandler::resolveThumbnailFramePosition('10'), PHP_FLOAT_EPSILON);
		self::assertEqualsWithDelta(2.5, VideoHandler::resolveThumbnailFramePosition('5.0'), PHP_FLOAT_EPSILON);
	}

	public function testMiddleModeFallsBackToZeroWithoutDuration(): void
	{
		Configs::set('video_thumbnail_frame_mode', 'middle');

		self::assertEqualsWithDelta(0.0, VideoHandler::resolveThumbnailFramePosition(null), PHP_FLOAT_EPSILON);
		self::assertEqualsWithDelta(0.0, VideoHandler::resolveThumbnailFramePosition('not-a-number'), PHP_FLOAT_EPSILON);
	}

	public function testFirstModeAlwaysReturnsZero(): void
	{
		Configs::set('video_thumbnail_frame_mode', 'first');

		self::assertEqualsWithDelta(0.0, VideoHandler::resolveThumbnailFramePosition('10'), PHP_FLOAT_EPSILON);
		self::assertEqualsWithDelta(0.0, VideoHandler::resolveThumbnailFramePosition(null), PHP_FLOAT_EPSILON);
	}

	public function testCustomModeUsesConfiguredSeconds(): void
	{
		Configs::set('video_thumbnail_frame_mode', 'custom');
		Configs::set('video_thumbnail_frame_seconds', 7);

		self::assertEqualsWithDelta(7.0, VideoHandler::resolveThumbnailFramePosition('100'), PHP_FLOAT_EPSILON);
		self::assertEqualsWithDelta(7.0, VideoHandler::resolveThumbnailFramePosition(null), PHP_FLOAT_EPSILON);
	}
}
