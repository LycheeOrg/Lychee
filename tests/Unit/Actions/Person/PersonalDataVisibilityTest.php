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

use App\Actions\Person\PersonalDataVisibility;
use App\Models\Person;
use App\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\AbstractTestCase;

/**
 * Feature 128, FR-128-05, FR-128-06, ADR-128-01: S-128-06 … S-128-13 without HTTP.
 */
class PersonalDataVisibilityTest extends AbstractTestCase
{
	private const LINKED_USER_ID = 7;

	private static function user(int $id, bool $is_admin): User
	{
		$user = new User();
		$user->forceFill(['id' => $id, 'may_administrate' => $is_admin]);

		return $user;
	}

	private static function viewer(string $kind): ?User
	{
		return match ($kind) {
			'guest' => null,
			'other' => self::user(8, false),
			'linked' => self::user(self::LINKED_USER_ID, false),
			'admin' => self::user(1, true),
		};
	}

	private static function person(bool $is_hidden): Person
	{
		$person = new Person();
		$person->forceFill([
			'user_id' => self::LINKED_USER_ID,
			'is_birthdate_hidden' => $is_hidden,
			'is_age_hidden' => $is_hidden,
		]);

		return $person;
	}

	/**
	 * Viewer, global display setting, per-person hide switch, expected.
	 *
	 * @return array<string,array{0:string,1:bool,2:bool,3:bool}>
	 */
	public static function rulesProvider(): array
	{
		return [
			// S-128-06: guests never.
			'guest, on, shown' => ['guest', true, false, false],
			'guest, off, shown' => ['guest', false, false, false],
			// S-128-07 … S-128-11: other logged-in users follow the setting and the switch.
			'other, on, shown' => ['other', true, false, true],
			'other, off, shown' => ['other', false, false, false],
			'other, on, hidden' => ['other', true, true, false],
			'other, off, hidden' => ['other', false, true, false],
			// S-128-13: admins and the linked user always (Q-128-02 B).
			'linked, off, hidden' => ['linked', false, true, true],
			'linked, on, shown' => ['linked', true, false, true],
			'admin, off, hidden' => ['admin', false, true, true],
			'admin, on, shown' => ['admin', true, false, true],
		];
	}

	#[DataProvider('rulesProvider')]
	public function testBirthdate(string $viewer, bool $is_enabled, bool $is_hidden, bool $expected): void
	{
		self::assertSame($expected, PersonalDataVisibility::canSeeBirthdate(self::viewer($viewer), self::person($is_hidden), $is_enabled, is_supporter: true));
	}

	#[DataProvider('rulesProvider')]
	public function testAge(string $viewer, bool $is_enabled, bool $is_hidden, bool $expected): void
	{
		self::assertSame($expected, PersonalDataVisibility::canSeeAge(self::viewer($viewer), self::person($is_hidden), $is_enabled, is_supporter: true));
	}

	public function testSwitchesAreIndependent(): void
	{
		// S-128-12: birthdate hidden, age shown.
		$person = self::person(false);
		$person->is_birthdate_hidden = true;
		$other = self::viewer('other');

		self::assertFalse(PersonalDataVisibility::canSeeBirthdate($other, $person, true, is_supporter: true));
		self::assertTrue(PersonalDataVisibility::canSeeAge($other, $person, true, is_supporter: true));
	}

	public function testUnlinkedPersonDoesNotMatchAGuest(): void
	{
		$person = self::person(false);
		$person->user_id = null;

		self::assertFalse(PersonalDataVisibility::canSeeAge(null, $person, true, is_supporter: true));
	}

	/**
	 * @return array<string,array{0:string}>
	 */
	public static function viewersProvider(): array
	{
		return ['guest' => ['guest'], 'other' => ['other'], 'linked' => ['linked'], 'admin' => ['admin']];
	}

	// FR-128-17, S-128-27: without SE nobody sees either, admins and the linked user included.
	#[DataProvider('viewersProvider')]
	public function testNobodyWithoutSupporterEdition(string $viewer): void
	{
		$person = self::person(false);

		self::assertFalse(PersonalDataVisibility::canSeeBirthdate(self::viewer($viewer), $person, true, is_supporter: false));
		self::assertFalse(PersonalDataVisibility::canSeeAge(self::viewer($viewer), $person, true, is_supporter: false));
	}
}
