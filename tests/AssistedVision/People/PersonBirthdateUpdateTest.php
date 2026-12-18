<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

/**
 * @noinspection PhpDocMissingThrowsInspection
 * @noinspection PhpUnhandledExceptionInspection
 */

namespace Tests\AssistedVision\People;

use App\Models\Configs;
use App\Models\Person;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature_v2\Base\BaseApiWithDataTest;

/**
 * Feature 128: `PATCH /Person/{id}` birthdate and switches (FR-128-02 … FR-128-04, FR-128-12).
 * Public face mode, so any logged-in user may rename an unlinked person.
 */
class PersonBirthdateUpdateTest extends BaseApiWithDataTest
{
	private Person $unlinked;
	private Person $linked;

	protected function setUp(): void
	{
		parent::setUp();
		// Birthdates and ages are a Supporter Edition feature (FR-128-17).
		$this->requireSe();

		Configs::set('ai_vision_enabled', '1');
		Configs::set('ai_vision_face_enabled', '1');
		Configs::set('ai_vision_face_permission_mode', 'public');

		$this->unlinked = Person::factory()->with_name('Unlinked')->create();
		$this->linked = Person::factory()->with_name('Linked')->linked_to($this->userMayUpload1)->create();
	}

	protected function tearDown(): void
	{
		Carbon::setTestNow();
		DB::table('faces')->delete();
		DB::table('persons')->delete();
		$this->resetSe();
		parent::tearDown();
	}

	// S-128-01
	public function testLinkedUserSetsFullDate(): void
	{
		$response = $this->actingAs($this->userMayUpload1)->patchJson('Person/' . $this->linked->id, ['birthdate' => '1990-03-12']);

		$this->assertOk($response);
		self::assertSame('1990-03-12', $response->json('birthdate'));
		$this->linked->refresh();
		self::assertSame('1990-03-12', $this->linked->birthdate?->toDateString());
		self::assertFalse($this->linked->is_birthdate_year_only);
	}

	// S-128-02
	public function testAdminSetsYearOnlyOnUnlinkedPerson(): void
	{
		$response = $this->actingAs($this->admin)->patchJson('Person/' . $this->unlinked->id, ['birthdate' => '1990']);

		$this->assertOk($response);
		self::assertSame('1990', $response->json('birthdate'));
		$this->unlinked->refresh();
		self::assertSame('1990-01-01', $this->unlinked->birthdate?->toDateString());
		self::assertTrue($this->unlinked->is_birthdate_year_only);
	}

	// S-128-03
	public function testNullClearsBirthdateAndYearOnlyFlag(): void
	{
		$person = Person::factory()->with_birthdate('1990')->linked_to($this->userMayUpload2)->create();

		$response = $this->actingAs($this->admin)->patchJson('Person/' . $person->id, ['birthdate' => null]);

		$this->assertOk($response);
		self::assertNull($response->json('birthdate'));
		$person->refresh();
		self::assertNull($person->birthdate);
		self::assertFalse($person->is_birthdate_year_only);
	}

	public function testOmittedBirthdateIsKept(): void
	{
		$person = Person::factory()->with_birthdate('1990-03-12')->create();

		$response = $this->actingAs($this->admin)->patchJson('Person/' . $person->id, ['name' => 'Renamed']);

		$this->assertOk($response);
		self::assertSame('1990-03-12', $person->refresh()->birthdate?->toDateString());
	}

	public function testTodayIsAccepted(): void
	{
		Carbon::setTestNow('2026-12-06 12:00:00');

		$response = $this->actingAs($this->admin)->patchJson('Person/' . $this->unlinked->id, ['birthdate' => '2026-12-06']);

		$this->assertOk($response);
	}

	public function testSwitchesAreStored(): void
	{
		$response = $this->actingAs($this->userMayUpload1)->patchJson('Person/' . $this->linked->id, [
			'is_birthdate_hidden' => true,
			'is_age_hidden' => true,
		]);

		$this->assertOk($response);
		self::assertTrue($response->json('is_birthdate_hidden'));
		self::assertTrue($response->json('is_age_hidden'));
		$this->linked->refresh();
		self::assertTrue($this->linked->is_birthdate_hidden);
		self::assertTrue($this->linked->is_age_hidden);
	}

	/**
	 * @return array<string,array{0:mixed}>
	 */
	public static function invalidBirthdateProvider(): array
	{
		return [
			'not a real date' => ['1990-02-30'],
			'two-digit year' => ['90'],
			'unpadded month and day' => ['1990-3-1'],
			'tomorrow' => ['2026-12-07'],
			'next year' => ['2027'],
			'before year 1000' => ['0999'],
			'letters' => ['abcd'],
			'with time' => ['1990-03-12 10:00:00'],
			'integer' => [1990],
		];
	}

	// S-128-04
	#[DataProvider('invalidBirthdateProvider')]
	public function testInvalidBirthdateIsRejected(mixed $birthdate): void
	{
		Carbon::setTestNow('2026-12-06 12:00:00');

		$response = $this->actingAs($this->admin)->patchJson('Person/' . $this->unlinked->id, ['birthdate' => $birthdate]);

		$this->assertUnprocessable($response);
		self::assertNull($this->unlinked->refresh()->birthdate);
	}

	public function testInvalidSwitchIsRejected(): void
	{
		$response = $this->actingAs($this->admin)->patchJson('Person/' . $this->unlinked->id, ['is_age_hidden' => 'maybe']);

		$this->assertUnprocessable($response);
	}

	/**
	 * @return array<string,array{0:array<string,mixed>}>
	 */
	public static function protectedFieldsProvider(): array
	{
		return [
			'birthdate' => [['birthdate' => '1990']],
			'birthdate cleared' => [['birthdate' => null]],
			'hide birthdate' => [['is_birthdate_hidden' => true]],
			'hide age' => [['is_age_hidden' => true]],
			'with a rename' => [['name' => 'Renamed', 'birthdate' => '1990']],
		];
	}

	// S-128-05: a user who may rename the unlinked person may not touch its birthdate.
	#[DataProvider('protectedFieldsProvider')]
	public function testUserWhoMayRenameCannotChangeBirthdateOfUnlinkedPerson(array $payload): void
	{
		$response = $this->actingAs($this->userMayUpload2)->patchJson('Person/' . $this->unlinked->id, $payload);

		$this->assertForbidden($response);
		$this->unlinked->refresh();
		self::assertSame('Unlinked', $this->unlinked->name);
		self::assertNull($this->unlinked->birthdate);
		self::assertFalse($this->unlinked->is_birthdate_hidden);
		self::assertFalse($this->unlinked->is_age_hidden);
	}

	// S-128-05: another user may not touch the birthdate of a linked person.
	#[DataProvider('protectedFieldsProvider')]
	public function testOtherUserCannotChangeBirthdateOfLinkedPerson(array $payload): void
	{
		$response = $this->actingAs($this->userMayUpload2)->patchJson('Person/' . $this->linked->id, $payload);

		$this->assertForbidden($response);
		self::assertNull($this->linked->refresh()->birthdate);
	}

	public function testGuestCannotChangeBirthdate(): void
	{
		$response = $this->patchJson('Person/' . $this->unlinked->id, ['birthdate' => '1990']);

		$this->assertUnauthorized($response);
	}

	public function testUserMayStillRenameUnlinkedPerson(): void
	{
		$response = $this->actingAs($this->userMayUpload2)->patchJson('Person/' . $this->unlinked->id, ['name' => 'Renamed']);

		$this->assertOk($response);
		self::assertFalse($response->json('can_edit_birthdate'));
	}

	// FR-128-04: the linked user changes their own birthdate in a mode where they may not rename.
	public function testLinkedUserSetsBirthdateInPrivacyPreservingMode(): void
	{
		Configs::set('ai_vision_face_permission_mode', 'privacy-preserving');

		$this->assertOk($response = $this->actingAs($this->userMayUpload1)->getJson('Person/' . $this->linked->id));
		self::assertTrue($response->json('can_edit_birthdate'));

		$response = $this->actingAs($this->userMayUpload1)->patchJson('Person/' . $this->linked->id, ['birthdate' => '1990', 'is_age_hidden' => true]);

		$this->assertOk($response);
		self::assertSame('1990', $response->json('birthdate'));
		self::assertTrue($this->linked->refresh()->is_age_hidden);
	}

	public function testLinkedUserCannotRenameWithBirthdateInPrivacyPreservingMode(): void
	{
		Configs::set('ai_vision_face_permission_mode', 'privacy-preserving');

		$response = $this->actingAs($this->userMayUpload1)->patchJson('Person/' . $this->linked->id, ['name' => 'Renamed', 'birthdate' => '1990']);

		$this->assertForbidden($response);
		$this->linked->refresh();
		self::assertSame('Linked', $this->linked->name);
		self::assertNull($this->linked->birthdate);
	}

	public function testOtherUserCannotChangeBirthdateInPrivacyPreservingMode(): void
	{
		Configs::set('ai_vision_face_permission_mode', 'privacy-preserving');

		$response = $this->actingAs($this->userMayUpload2)->patchJson('Person/' . $this->linked->id, ['birthdate' => '1990']);

		$this->assertForbidden($response);
		self::assertNull($this->linked->refresh()->birthdate);
	}

	// FR-128-04: in restricted mode the linked user may not open their person, nor change its birthdate.
	public function testLinkedUserCannotChangeBirthdateInRestrictedMode(): void
	{
		Configs::set('ai_vision_face_permission_mode', 'restricted');

		$response = $this->actingAs($this->userMayUpload1)->patchJson('Person/' . $this->linked->id, ['birthdate' => '1990']);

		$this->assertForbidden($response);
		self::assertNull($this->linked->refresh()->birthdate);
	}

	// FR-128-01: a day the application time zone skips keeps its date (Pacific/Apia skipped 30 December 2011).
	public function testSkippedLocalDayIsKept(): void
	{
		$timezone = date_default_timezone_get();
		date_default_timezone_set('Pacific/Apia');
		try {
			$response = $this->actingAs($this->admin)->patchJson('Person/' . $this->unlinked->id, ['birthdate' => '2011-12-30']);
			$stored = $this->unlinked->refresh()->birthdate?->toDateString();
		} finally {
			date_default_timezone_set($timezone);
		}

		$this->assertOk($response);
		self::assertSame('2011-12-30', $response->json('birthdate'));
		self::assertSame('2011-12-30', $stored);
	}

	public function testCanEditBirthdateFlag(): void
	{
		$this->assertOk($response = $this->actingAs($this->userMayUpload1)->getJson('Person/' . $this->linked->id));
		self::assertTrue($response->json('can_edit_birthdate'));

		$this->assertOk($response = $this->actingAs($this->admin)->getJson('Person/' . $this->unlinked->id));
		self::assertTrue($response->json('can_edit_birthdate'));

		$this->assertOk($response = $this->actingAs($this->userMayUpload2)->getJson('Person/' . $this->linked->id));
		self::assertFalse($response->json('can_edit_birthdate'));
	}

	// FR-128-12
	public function testNewPersonHasNoBirthdate(): void
	{
		$response = $this->actingAs($this->userMayUpload1)->postJson('Person', ['name' => 'Newborn']);

		$this->assertCreated($response);
		self::assertNull($response->json('birthdate'));
		self::assertFalse($response->json('is_birthdate_hidden'));
		self::assertFalse($response->json('is_age_hidden'));
		self::assertNull($response->json('current_age'));
		$person = Person::query()->findOrFail($response->json('id'));
		self::assertNull($person->birthdate);
		self::assertFalse($person->is_birthdate_year_only);
	}

	/**
	 * @return array<string,array{0:array<string,mixed>}>
	 */
	public static function supporterFieldsProvider(): array
	{
		return [
			'birthdate' => [['birthdate' => '1990']],
			'hide birthdate' => [['is_birthdate_hidden' => true]],
			'hide age' => [['is_age_hidden' => true]],
		];
	}

	// FR-128-17, S-128-28: without SE, a birthdate or a switch turned on is refused, for admins too.
	#[DataProvider('supporterFieldsProvider')]
	public function testSettingRequiresSupporterEdition(array $payload): void
	{
		$this->resetSe();

		$response = $this->actingAs($this->admin)->patchJson('Person/' . $this->linked->id, $payload);

		$this->assertUnprocessable($response);
		$response->assertSee('Supporter Edition');
		$this->linked->refresh();
		self::assertNull($this->linked->birthdate);
		self::assertFalse($this->linked->is_birthdate_hidden);
		self::assertFalse($this->linked->is_age_hidden);
	}

	// FR-128-17, S-128-28: clearing still passes without SE.
	public function testClearingWorksWithoutSupporterEdition(): void
	{
		$person = Person::factory()->with_birthdate('1990')->birthdate_hidden()->age_hidden()->linked_to($this->userMayUpload2)->create();
		$this->resetSe();

		$response = $this->actingAs($this->admin)->patchJson('Person/' . $person->id, ['birthdate' => null, 'is_birthdate_hidden' => false, 'is_age_hidden' => false]);

		$this->assertOk($response);
		$person->refresh();
		self::assertNull($person->birthdate);
		self::assertFalse($person->is_birthdate_hidden);
		self::assertFalse($person->is_age_hidden);
	}
}
