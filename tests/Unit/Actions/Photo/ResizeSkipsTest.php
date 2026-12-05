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

namespace Tests\Unit\Actions\Photo;

use App\Actions\Photo\ResizeOriginal\ResizeOutcome;
use App\Actions\Photo\ResizeOriginal\ResizeSkips;
use App\DTO\ImageDimension;
use App\Enum\OriginalResizeSkipReason;
use App\Enum\ResizeSkipReason;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\AbstractTestCase;

/**
 * Feature 126 (FR-126-02, DO-126-02, S-126-25, Q-126-12 A): only the outcomes
 * the file decides, and failures, are recorded in `original_resize_skips`.
 */
class ResizeSkipsTest extends AbstractTestCase
{
	/**
	 * @return array<string,array{ResizeOutcome,?OriginalResizeSkipReason}>
	 */
	public static function outcomeProvider(): array
	{
		return [
			'resized' => [ResizeOutcome::resized(new ImageDimension(200, 150)), null],
			'symbolic link' => [ResizeOutcome::skipped(ResizeSkipReason::SYMLINK), OriginalResizeSkipReason::SYMLINK],
			'animated' => [ResizeOutcome::skipped(ResizeSkipReason::ANIMATED), OriginalResizeSkipReason::ANIMATED],
			'failed' => [ResizeOutcome::failed(new \RuntimeException('broken')), OriginalResizeSkipReason::FAILED],
			'within limits' => [ResizeOutcome::skipped(ResizeSkipReason::WITHIN_LIMITS), null],
			'turned off' => [ResizeOutcome::skipped(ResizeSkipReason::DISABLED), null],
			'not eligible' => [ResizeOutcome::skipped(ResizeSkipReason::GIF), null],
			'no original' => [ResizeOutcome::skipped(ResizeSkipReason::NO_ORIGINAL), null],
			'sold, left out by the query' => [ResizeOutcome::skipped(ResizeSkipReason::SOLD), null],
			'offered in the shop, left out by the query' => [ResizeOutcome::skipped(ResizeSkipReason::PURCHASABLE), null],
			'busy, tried again by the next batch' => [ResizeOutcome::skipped(ResizeSkipReason::BUSY), null],
			'changed by another writer, tried again by the next batch' => [ResizeOutcome::skipped(ResizeSkipReason::CHANGED), null],
		];
	}

	#[DataProvider('outcomeProvider')]
	public function testReasonFor(ResizeOutcome $outcome, ?OriginalResizeSkipReason $expected): void
	{
		self::assertSame($expected, ResizeSkips::reasonFor($outcome));
	}
}
