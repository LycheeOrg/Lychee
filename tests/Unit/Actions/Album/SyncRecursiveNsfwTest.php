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

namespace Tests\Unit\Actions\Album;

use App\Actions\Album\SyncRecursiveNsfw;
use App\DTO\NestedSetRange;
use Tests\AbstractTestCase;

/**
 * Feature 103 (FR-103-11): the nested-set ranges a recursive NSFW sync writes.
 */
class SyncRecursiveNsfwTest extends AbstractTestCase
{
	public function testNoRanges(): void
	{
		self::assertEquals([], SyncRecursiveNsfw::outermostRanges([]));
	}

	public function testDisjointRangesAreKept(): void
	{
		self::assertEquals(self::ranges([1, 4], [5, 8]), SyncRecursiveNsfw::outermostRanges(self::ranges([1, 4], [5, 8])));
	}

	public function testNestedRangesCollapseIntoTheOutermost(): void
	{
		self::assertEquals(self::ranges([1, 10]), SyncRecursiveNsfw::outermostRanges(self::ranges([1, 10], [2, 3], [4, 9], [5, 6])));
	}

	public function testRangeAfterANestedOneIsKept(): void
	{
		self::assertEquals(self::ranges([1, 4], [5, 6]), SyncRecursiveNsfw::outermostRanges(self::ranges([1, 4], [2, 3], [5, 6])));
	}

	public function testUnsortedInput(): void
	{
		self::assertEquals(self::ranges([1, 10], [11, 12]), SyncRecursiveNsfw::outermostRanges(self::ranges([5, 6], [11, 12], [1, 10])));
	}

	/**
	 * @param array{0:int,1:int} ...$pairs `[_lft, _rgt]` pairs
	 *
	 * @return NestedSetRange[]
	 */
	private static function ranges(array ...$pairs): array
	{
		return array_map(fn (array $pair): NestedSetRange => new NestedSetRange($pair[0], $pair[1]), $pairs);
	}
}
