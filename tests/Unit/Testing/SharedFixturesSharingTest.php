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

namespace Tests\Unit\Testing;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Depends;
use Tests\AbstractTestCase;
use Tests\Support\SharedFixtures;

/**
 * S-120-11: a class that shares the fixtures gets them built by `AbstractTestCase` before its first test,
 * and reused by the next one (Feature 120, FR-120-07).
 */
class SharedFixturesSharingTest extends AbstractTestCase
{
	private static int $builds_after_first = -1;

	protected static function sharesFixtures(): bool
	{
		return true;
	}

	/**
	 * @return array<string,User>
	 */
	protected static function buildSharedFixtures(): array
	{
		return [
			'admin' => User::factory()->may_administrate()->create(),
			'user' => User::factory()->create(),
		];
	}

	public function testFixturesAreBuiltBeforeTheTest(): void
	{
		self::assertSame(2, DB::table('users')->count());
		self::assertSame(['admin', 'user'], array_keys(SharedFixtures::restore()));
		self::$builds_after_first = SharedFixtures::builds();
	}

	#[Depends('testFixturesAreBuiltBeforeTheTest')]
	public function testNextSharingTestReusesThem(): void
	{
		self::assertSame(self::$builds_after_first, SharedFixtures::builds());
		self::assertSame(2, DB::table('users')->count());
	}
}
