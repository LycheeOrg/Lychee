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

use App\Enum\LightroomAccess;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\AbstractTestCase;

/**
 * Feature 132, FR-132-07, FR-132-08, DO-132-02: the access ladder of the
 * Lightroom visibility and preset export settings.
 */
class LightroomAccessTest extends AbstractTestCase
{
	public function testValues(): void
	{
		$this->assertSame(
			['guest', 'authenticated', 'owner', 'admin', 'none'],
			array_map(fn (LightroomAccess $l) => $l->value, LightroomAccess::cases())
		);
	}

	/**
	 * @return array<string,array{LightroomAccess,bool,bool,bool,bool}>
	 */
	public static function ladder(): array
	{
		// level, logged in, owner, admin, expected
		return [
			'guest lets a guest in' => [LightroomAccess::GUEST, false, false, false, true],
			'authenticated refuses a guest' => [LightroomAccess::AUTHENTICATED, false, false, false, false],
			'authenticated lets a user in' => [LightroomAccess::AUTHENTICATED, true, false, false, true],
			'owner refuses a user' => [LightroomAccess::OWNER, true, false, false, false],
			'owner lets the owner in' => [LightroomAccess::OWNER, true, true, false, true],
			'owner lets an admin in' => [LightroomAccess::OWNER, true, false, true, true],
			'admin refuses the owner' => [LightroomAccess::ADMIN, true, true, false, false],
			'admin lets an admin in' => [LightroomAccess::ADMIN, true, false, true, true],
			'none refuses the owner' => [LightroomAccess::NONE, true, true, false, false],
			'none refuses an admin' => [LightroomAccess::NONE, true, true, true, false],
		];
	}

	#[DataProvider('ladder')]
	public function testAllows(LightroomAccess $level, bool $is_logged_in, bool $is_owner, bool $is_admin, bool $expected): void
	{
		$this->assertSame($expected, $level->allows($is_logged_in, $is_owner, $is_admin));
	}
}
