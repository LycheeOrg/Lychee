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
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Feature_v2\Base\BaseApiWithDataTest;

/**
 * Feature 128: birthdate and current age in `PersonResource` (FR-128-05, FR-128-06, FR-128-10, ADR-128-01).
 * Public face mode, so guests may see the person at all.
 */
class PersonBirthdateVisibilityTest extends BaseApiWithDataTest
{
	private Person $person;

	protected function setUp(): void
	{
		parent::setUp();
		// Birthdates and ages are a Supporter Edition feature (FR-128-17).
		$this->requireSe();

		Carbon::setTestNow('2026-12-06 12:00:00');
		Configs::set('ai_vision_enabled', '1');
		Configs::set('ai_vision_face_enabled', '1');
		Configs::set('ai_vision_face_permission_mode', 'public');

		// Linked to userMayUpload1; userMayUpload2 is "another logged-in user".
		$this->person = Person::factory()->with_name('Alice')->with_birthdate('1990-03-12')->linked_to($this->userMayUpload1)->create();
	}

	protected function tearDown(): void
	{
		Carbon::setTestNow();
		DB::table('faces')->delete();
		DB::table('persons')->delete();
		$this->resetSe();
		parent::tearDown();
	}

	private function show(?User $viewer): TestResponse
	{
		$response = $viewer === null
			? $this->getJson('Person/' . $this->person->id)
			: $this->actingAs($viewer)->getJson('Person/' . $this->person->id);
		$this->assertOk($response);

		return $response;
	}

	private function settings(bool $birthdate, bool $age): void
	{
		Configs::set('ai_vision_face_birthdate_display_enabled', $birthdate ? '1' : '0');
		Configs::set('ai_vision_face_age_display_enabled', $age ? '1' : '0');
	}

	private function hide(bool $birthdate, bool $age): void
	{
		$this->person->is_birthdate_hidden = $birthdate;
		$this->person->is_age_hidden = $age;
		$this->person->save();
	}

	// S-128-06
	public function testGuestNeverSeesBirthdateOrAge(): void
	{
		$this->settings(birthdate: true, age: true);

		$response = $this->show(null);

		self::assertNull($response->json('birthdate'));
		self::assertNull($response->json('current_age'));
		self::assertFalse($response->json('can_edit_birthdate'));
	}

	// S-128-07, S-128-10: defaults (birthdate off, age on).
	public function testOtherUserWithDefaults(): void
	{
		$response = $this->show($this->userMayUpload2);

		self::assertNull($response->json('birthdate'));
		self::assertSame(['years' => 36, 'months' => null, 'is_approximate' => false], $response->json('current_age'));
	}

	// S-128-08
	public function testOtherUserSeesBirthdateWhenEnabled(): void
	{
		$this->settings(birthdate: true, age: true);

		self::assertSame('1990-03-12', $this->show($this->userMayUpload2)->json('birthdate'));
	}

	// S-128-09, S-128-12
	public function testOtherUserBirthdateHiddenAgeShown(): void
	{
		$this->settings(birthdate: true, age: true);
		$this->hide(birthdate: true, age: false);

		$response = $this->show($this->userMayUpload2);

		self::assertNull($response->json('birthdate'));
		self::assertSame(36, $response->json('current_age.years'));
		self::assertTrue($response->json('is_birthdate_hidden'));
		self::assertFalse($response->json('is_age_hidden'));
	}

	// S-128-11
	public function testOtherUserNoAgeWhenDisabledOrHidden(): void
	{
		$this->settings(birthdate: true, age: false);
		self::assertNull($this->show($this->userMayUpload2)->json('current_age'));

		$this->settings(birthdate: true, age: true);
		$this->hide(birthdate: false, age: true);
		self::assertNull($this->show($this->userMayUpload2)->json('current_age'));
	}

	// S-128-13
	public function testLinkedUserAndAdminAlwaysSeeBoth(): void
	{
		$this->settings(birthdate: false, age: false);
		$this->hide(birthdate: true, age: true);

		foreach ([$this->userMayUpload1, $this->admin] as $viewer) {
			$response = $this->show($viewer);
			self::assertSame('1990-03-12', $response->json('birthdate'));
			self::assertSame(36, $response->json('current_age.years'));
		}
	}

	public function testYearOnlyBirthdate(): void
	{
		$this->person->birthdate = Carbon::parse('1962-01-01');
		$this->person->is_birthdate_year_only = true;
		$this->person->save();

		$response = $this->show($this->admin);

		self::assertSame('1962', $response->json('birthdate'));
		self::assertSame(['years' => 64, 'months' => null, 'is_approximate' => true], $response->json('current_age'));
	}

	public function testBabyCurrentAgeInMonths(): void
	{
		$this->person->birthdate = Carbon::parse('2026-05-01');
		$this->person->save();

		self::assertSame(['years' => 0, 'months' => 7, 'is_approximate' => false], $this->show($this->admin)->json('current_age'));
	}

	public function testNoBirthdateNoAge(): void
	{
		$this->person->birthdate = null;
		$this->person->save();

		$response = $this->show($this->admin);

		self::assertNull($response->json('birthdate'));
		self::assertNull($response->json('current_age'));
	}

	// FR-128-10: the People list carries the same fields, per person.
	public function testPeopleListFollowsTheSameRules(): void
	{
		$this->settings(birthdate: true, age: true);
		Person::factory()->with_name('Bob')->with_birthdate('1962')->birthdate_hidden()->create();

		$response = $this->actingAs($this->userMayUpload2)->getJson('People');
		$this->assertOk($response);

		$people = collect($response->json('data'))->keyBy('name');
		self::assertSame('1990-03-12', $people['Alice']['birthdate']);
		self::assertSame(36, $people['Alice']['current_age']['years']);
		self::assertNull($people['Bob']['birthdate']);
		self::assertSame(['years' => 64, 'months' => null, 'is_approximate' => true], $people['Bob']['current_age']);
	}

	public function testPeopleListAsGuest(): void
	{
		$this->settings(birthdate: true, age: true);

		$response = $this->getJson('People');
		$this->assertOk($response);
		self::assertNotEmpty($response->json('data'));
		foreach ($response->json('data') as $person) {
			self::assertNull($person['birthdate']);
			self::assertNull($person['current_age']);
		}
	}

	// S-128-22: no extra query for the People list.
	public function testPeopleListQueryCountDoesNotDependOnBirthdates(): void
	{
		Person::factory()->count(3)->with_birthdate('1980-06-01')->create();
		$this->settings(birthdate: true, age: true);
		$with = $this->countQueries(fn () => $this->actingAs($this->userMayUpload2)->getJson('People'));

		DB::table('persons')->update(['birthdate' => null]);
		$this->settings(birthdate: false, age: false);
		$without = $this->countQueries(fn () => $this->actingAs($this->userMayUpload2)->getJson('People'));

		self::assertSame($without, $with);
	}

	/**
	 * Queries of the second of two identical requests (the first one reloads the configs).
	 */
	private function countQueries(callable $request): int
	{
		$this->assertOk($request());
		DB::flushQueryLog();
		DB::enableQueryLog();
		$this->assertOk($request());
		$count = count(DB::getQueryLog());
		DB::disableQueryLog();

		return $count;
	}

	// FR-128-17, S-128-27: without SE nobody gets a birthdate or an age, admins and the linked user included.
	public function testNothingWithoutSupporterEdition(): void
	{
		$this->settings(birthdate: true, age: true);
		$this->resetSe();

		foreach ([$this->userMayUpload1, $this->admin] as $viewer) {
			$response = $this->show($viewer);
			self::assertNull($response->json('birthdate'));
			self::assertNull($response->json('current_age'));
			self::assertFalse($response->json('can_edit_birthdate'));
		}

		$response = $this->actingAs($this->admin)->getJson('People');
		$this->assertOk($response);
		self::assertNotEmpty($response->json('data'));
		foreach ($response->json('data') as $person) {
			self::assertNull($person['birthdate']);
			self::assertNull($person['current_age']);
			self::assertFalse($person['can_edit_birthdate']);
		}
	}
}
