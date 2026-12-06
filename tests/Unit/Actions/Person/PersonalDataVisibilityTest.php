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
use App\Repositories\ConfigManager;
use LycheeVerify\Contract\VerifyInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\AbstractTestCase;

/**
 * Feature 128, FR-128-05, FR-128-06, FR-128-17, ADR-128-01: S-128-06 … S-128-13, S-128-27 without HTTP.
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
	 * The service as the container builds it, on fake settings and licence.
	 */
	private static function visibility(bool $birthdate_shown, bool $age_shown, bool $is_supporter = true): PersonalDataVisibility
	{
		$configs = \Mockery::mock(ConfigManager::class);
		$configs->shouldReceive('getValueAsBool')->andReturnUsing(fn (string $key): bool => match ($key) {
			'ai_vision_face_birthdate_display_enabled' => $birthdate_shown,
			'ai_vision_face_age_display_enabled' => $age_shown,
		});
		$verify = \Mockery::mock(VerifyInterface::class);
		$verify->shouldReceive('is_supporter')->andReturn($is_supporter);

		return new PersonalDataVisibility($configs, $verify);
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

	// The other setting is set the opposite way: each rule must read its own.
	#[DataProvider('rulesProvider')]
	public function testBirthdate(string $viewer, bool $is_enabled, bool $is_hidden, bool $expected): void
	{
		$visibility = self::visibility(birthdate_shown: $is_enabled, age_shown: !$is_enabled);

		self::assertSame($expected, $visibility->canSeeBirthdate(self::viewer($viewer), self::person($is_hidden)));
	}

	#[DataProvider('rulesProvider')]
	public function testAge(string $viewer, bool $is_enabled, bool $is_hidden, bool $expected): void
	{
		$visibility = self::visibility(birthdate_shown: !$is_enabled, age_shown: $is_enabled);

		self::assertSame($expected, $visibility->canSeeAge(self::viewer($viewer), self::person($is_hidden)));
	}

	public function testSwitchesAreIndependent(): void
	{
		// S-128-12: birthdate hidden, age shown.
		$person = self::person(false);
		$person->is_birthdate_hidden = true;
		$other = self::viewer('other');
		$visibility = self::visibility(birthdate_shown: true, age_shown: true);

		self::assertFalse($visibility->canSeeBirthdate($other, $person));
		self::assertTrue($visibility->canSeeAge($other, $person));
	}

	public function testUnlinkedPersonDoesNotMatchAGuest(): void
	{
		$person = self::person(false);
		$person->user_id = null;

		self::assertFalse(self::visibility(birthdate_shown: true, age_shown: true)->canSeeAge(null, $person));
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
		$visibility = self::visibility(birthdate_shown: true, age_shown: true, is_supporter: false);

		self::assertFalse($visibility->isAvailable());
		self::assertFalse($visibility->canSeeBirthdate(self::viewer($viewer), $person));
		self::assertFalse($visibility->canSeeAge(self::viewer($viewer), $person));
	}

	public function testAvailableWithSupporterEdition(): void
	{
		self::assertTrue(self::visibility(birthdate_shown: false, age_shown: false)->isAvailable());
	}
}
