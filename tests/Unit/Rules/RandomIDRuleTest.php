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

namespace Tests\Unit\Rules;

use App\Constants\RandomID;
use App\Rules\RandomIDRule;
use Tests\AbstractTestCase;

class RandomIDRuleTest extends AbstractTestCase
{
	public function testAcceptsAnId(): void
	{
		self::assertTrue(new RandomIDRule(false)->passes('id', str_repeat('a', RandomID::ID_LENGTH)));
		self::assertTrue(new RandomIDRule(true)->passes('id', null));
	}

	/**
	 * A value that is not a string fails the rule, never the request.
	 */
	public function testRefusesWhatIsNotAString(): void
	{
		foreach ([['x'], [str_repeat('a', RandomID::ID_LENGTH)], 42, true] as $value) {
			self::assertFalse(new RandomIDRule(true)->passes('id', $value));
		}
		self::assertFalse(new RandomIDRule(false)->passes('id', null));
	}
}
