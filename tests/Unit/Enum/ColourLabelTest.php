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

use App\Enum\ColourLabel;
use Tests\AbstractTestCase;

/**
 * Unit tests for the ColourLabel enum (Feature 129, FR-129-03, T-129-01).
 */
class ColourLabelTest extends AbstractTestCase
{
	public function testValues(): void
	{
		$this->assertSame(['red', 'yellow', 'green', 'blue'], array_map(fn (ColourLabel $l) => $l->value, ColourLabel::cases()));
	}

	public function testFromValue(): void
	{
		$this->assertSame(ColourLabel::RED, ColourLabel::from('red'));
		$this->assertSame(ColourLabel::BLUE, ColourLabel::from('blue'));
	}

	public function testUnknownValueReturnsNull(): void
	{
		$this->assertNull(ColourLabel::tryFrom('purple'));
		$this->assertNull(ColourLabel::tryFrom('Red'));
	}

	public function testValuesFitTheColumn(): void
	{
		foreach (ColourLabel::cases() as $case) {
			$this->assertLessThanOrEqual(8, strlen($case->value));
		}
	}
}
