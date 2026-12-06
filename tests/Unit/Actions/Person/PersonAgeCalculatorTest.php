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

namespace Tests\Unit\Actions\Person;

use App\Actions\Person\PersonAgeCalculator;
use App\DTO\PersonAge;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\AbstractTestCase;

/**
 * Feature 128, FR-128-07: S-128-14 … S-128-18.
 */
class PersonAgeCalculatorTest extends AbstractTestCase
{
	/**
	 * @return array<string,array{0:string,1:bool,2:string,3:int,4:int|null,5:bool}>
	 */
	public static function agesProvider(): array
	{
		return [
			// S-128-14
			'day before birthday' => ['1990-03-12', false, '2024-03-11', 33, null, false],
			'on birthday' => ['1990-03-12', false, '2024-03-12', 34, null, false],
			'birth day itself' => ['1990-03-12', false, '1990-03-12', 0, 0, false],
			// S-128-15
			'leap day, 28 February of a non-leap year' => ['2000-02-29', false, '2023-02-28', 22, null, false],
			'leap day, 1 March of a non-leap year' => ['2000-02-29', false, '2023-03-01', 23, null, false],
			'leap day, 29 February of a leap year' => ['2000-02-29', false, '2024-02-29', 24, null, false],
			// S-128-16
			'newborn' => ['2024-01-31', false, '2024-01-31', 0, 0, false],
			'end of a shorter month' => ['2024-01-31', false, '2024-02-29', 0, 0, false],
			'one month' => ['2024-01-31', false, '2024-03-01', 0, 1, false],
			'eleven months' => ['2024-01-31', false, '2025-01-30', 0, 11, false],
			'first birthday' => ['2024-01-31', false, '2025-01-31', 1, null, false],
			// S-128-17
			'year only, start of year' => ['1990-01-01', true, '2024-01-01', 34, null, true],
			'year only, end of year' => ['1990-01-01', true, '2024-12-31', 34, null, true],
			'year only, birth year' => ['1990-01-01', true, '1990-06-15', 0, null, true],
		];
	}

	#[DataProvider('agesProvider')]
	public function testAge(string $birthdate, bool $is_year_only, string $on, int $years, ?int $months, bool $is_approximate): void
	{
		$age = PersonAgeCalculator::compute(Carbon::parse($birthdate), $is_year_only, Carbon::parse($on));

		self::assertInstanceOf(PersonAge::class, $age);
		self::assertSame($years, $age->years);
		self::assertSame($months, $age->months);
		self::assertSame($is_approximate, $age->is_approximate);
	}

	/**
	 * @return array<string,array{0:string,1:bool,2:string}>
	 */
	public static function beforeBirthProvider(): array
	{
		return [
			// S-128-18
			'day before birth' => ['1990-03-12', false, '1990-03-11'],
			'year before birth' => ['1990-03-12', false, '1989-12-31'],
			'year only, year before' => ['1990-01-01', true, '1989-12-31'],
		];
	}

	#[DataProvider('beforeBirthProvider')]
	public function testNoAgeBeforeBirth(string $birthdate, bool $is_year_only, string $on): void
	{
		self::assertNull(PersonAgeCalculator::compute(Carbon::parse($birthdate), $is_year_only, Carbon::parse($on)));
	}

	public function testTimeOfDayAndTimezoneAreIgnored(): void
	{
		// The calendar date of the reference is what counts, in its own time zone.
		$on = Carbon::parse('2024-03-12 00:30:00', 'Pacific/Auckland');
		$age = PersonAgeCalculator::compute(Carbon::parse('1990-03-12'), false, $on);

		self::assertNotNull($age);
		self::assertSame(34, $age->years);
	}
}
