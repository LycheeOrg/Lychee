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

use App\Enum\CullingReach;
use App\Enum\CullingVisibility;
use App\Models\User;
use Tests\AbstractTestCase;

/**
 * Feature 129, FR-129-08, Q-129-32: which albums' culling values a viewer
 * receives under each level of `culling_visibility`.
 */
class CullingReachTest extends AbstractTestCase
{
	public function testValues(): void
	{
		self::assertSame(['anonymous', 'authenticated', 'editor'], array_map(fn (CullingVisibility $v) => $v->value, CullingVisibility::cases()));
	}

	public function testAdminsReceiveEveryAlbumAtEveryLevel(): void
	{
		$admin = new User();
		$admin->may_administrate = true;

		foreach (CullingVisibility::cases() as $visibility) {
			self::assertSame(CullingReach::ALL, CullingReach::of($admin, $visibility), $visibility->value);
		}
	}

	public function testGuests(): void
	{
		self::assertSame(CullingReach::ALL, CullingReach::of(null, CullingVisibility::ANONYMOUS));
		self::assertSame(CullingReach::NONE, CullingReach::of(null, CullingVisibility::AUTHENTICATED));
		self::assertSame(CullingReach::NONE, CullingReach::of(null, CullingVisibility::EDITOR));
	}

	public function testLoggedInUsers(): void
	{
		$user = new User();
		$user->may_administrate = false;

		self::assertSame(CullingReach::ALL, CullingReach::of($user, CullingVisibility::ANONYMOUS));
		self::assertSame(CullingReach::ALL, CullingReach::of($user, CullingVisibility::AUTHENTICATED));
		self::assertSame(CullingReach::EDITABLE, CullingReach::of($user, CullingVisibility::EDITOR));
	}
}
