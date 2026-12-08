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

use App\Enum\VisibilityLevel;
use App\Enum\VisibilityReach;
use App\Models\User;
use Tests\AbstractTestCase;

/**
 * Feature 129, FR-129-08, Q-129-32: which albums' culling values a viewer
 * receives under each level of `culling_visibility`.
 */
class VisibilityReachTest extends AbstractTestCase
{
	public function testValues(): void
	{
		self::assertSame(['anonymous', 'authenticated', 'editor'], array_map(fn (VisibilityLevel $v) => $v->value, VisibilityLevel::cases()));
	}

	public function testAdminsReceiveEveryAlbumAtEveryLevel(): void
	{
		$admin = new User();
		$admin->may_administrate = true;

		foreach (VisibilityLevel::cases() as $visibility) {
			self::assertSame(VisibilityReach::ALL, VisibilityReach::of($admin, $visibility), $visibility->value);
		}
	}

	public function testGuests(): void
	{
		self::assertSame(VisibilityReach::ALL, VisibilityReach::of(null, VisibilityLevel::ANONYMOUS));
		self::assertSame(VisibilityReach::NONE, VisibilityReach::of(null, VisibilityLevel::AUTHENTICATED));
		self::assertSame(VisibilityReach::NONE, VisibilityReach::of(null, VisibilityLevel::EDITOR));
	}

	public function testLoggedInUsers(): void
	{
		$user = new User();
		$user->may_administrate = false;

		self::assertSame(VisibilityReach::ALL, VisibilityReach::of($user, VisibilityLevel::ANONYMOUS));
		self::assertSame(VisibilityReach::ALL, VisibilityReach::of($user, VisibilityLevel::AUTHENTICATED));
		self::assertSame(VisibilityReach::EDITABLE, VisibilityReach::of($user, VisibilityLevel::EDITOR));
	}
}
