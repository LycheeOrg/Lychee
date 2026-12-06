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
 * Unit tests for the CullStatus enum (Feature 129, FR-129-02, FR-129-17, T-129-01, T-129-45).
 */
class CullStatusTest extends AbstractTestCase
{
	public function testValues(): void
	{
		$this->assertSame([-1, 0, 1], array_map(fn (CullStatus $s) => $s->value, CullStatus::cases()));
		$this->assertSame(['REJECTED', 'UNFLAGGED', 'PICKED'], array_map(fn (CullStatus $s) => $s->name, CullStatus::cases()));
	}

	public function testFromValue(): void
	{
		$this->assertSame(CullStatus::REJECTED, CullStatus::from(-1));
		$this->assertSame(CullStatus::UNFLAGGED, CullStatus::from(0));
		$this->assertSame(CullStatus::PICKED, CullStatus::from(1));
		$this->assertNull(CullStatus::tryFrom(2));
	}

	/**
	 * `cull:` search tokens (FR-129-17): only the two words, not `unflagged`.
	 */
	public function testFromToken(): void
	{
		$this->assertSame(CullStatus::PICKED, CullStatus::fromToken('picked'));
		$this->assertSame(CullStatus::REJECTED, CullStatus::fromToken('rejected'));
		$this->assertNull(CullStatus::fromToken('unflagged'));
		$this->assertNull(CullStatus::fromToken('1'));
	}
}
