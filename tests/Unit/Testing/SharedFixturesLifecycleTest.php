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
 * S-120-15: before each test of a class that does not share the fixtures, `AbstractTestCase` releases them
 * (Feature 120, FR-120-11).
 */
class SharedFixturesLifecycleTest extends AbstractTestCase
{
	public function testLeavesFixturesBuilt(): void
	{
		SharedFixtures::ensure(self::class, fn (): array => ['admin' => User::factory()->may_administrate()->create()], 'first');

		self::assertSame(1, DB::table('users')->count());
	}

	#[Depends('testLeavesFixturesBuilt')]
	public function testNextNonSharingTestStartsEmpty(): void
	{
		self::assertSame(0, DB::table('users')->count());
	}
}
