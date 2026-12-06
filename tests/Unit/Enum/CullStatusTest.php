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

use App\Enum\CullStatus;
use Tests\AbstractTestCase;

/**
 * Unit tests for the CullStatus enum (Feature 129, FR-129-02, T-129-01).
 */
class CullStatusTest extends AbstractTestCase
{
	public function testValues(): void
	{
		$this->assertSame(['picked', 'rejected'], array_map(fn (CullStatus $s) => $s->value, CullStatus::cases()));
	}

	public function testFromValue(): void
	{
		$this->assertSame(CullStatus::PICKED, CullStatus::from('picked'));
		$this->assertSame(CullStatus::REJECTED, CullStatus::from('rejected'));
	}

	public function testUnknownValueReturnsNull(): void
	{
		$this->assertNull(CullStatus::tryFrom('unflagged'));
		$this->assertNull(CullStatus::tryFrom(''));
	}

	public function testValuesFitTheColumn(): void
	{
		foreach (CullStatus::cases() as $case) {
			$this->assertLessThanOrEqual(8, strlen($case->value));
		}
	}
}
