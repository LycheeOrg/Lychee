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
use App\Models\Face;
use App\Models\Person;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Feature_v2\Base\BaseApiWithDataTest;

/**
 * Feature 128: ages in `GET /Person/{id}/photos` (FR-128-09, ADR-128-01).
 * photo4 and subPhoto4 are public, so every viewer lists them in public face mode.
 */
class PersonPhotosAgeTest extends BaseApiWithDataTest
{
	private Person $person;

	protected function setUp(): void
	{
		parent::setUp();
		// Birthdates and ages are a Supporter Edition feature (FR-128-17).
		$this->requireSe();

		Configs::set('ai_vision_enabled', '1');
		Configs::set('ai_vision_face_enabled', '1');
		Configs::set('ai_vision_face_permission_mode', 'public');

		$this->person = Person::factory()->with_name('Alice')->with_birthdate('1990-03-12')->linked_to($this->userMayUpload1)->create();
		Face::factory()->for_photo($this->photo4)->for_person($this->person)->create();
		Face::factory()->for_photo($this->subPhoto4)->for_person($this->person)->create();

		$this->photo4->taken_at = Carbon::parse('2024-03-12 10:00:00', 'Europe/Paris');
		$this->photo4->save();
		// subPhoto4 has no taken date: no age (S-128-19).
		$this->subPhoto4->taken_at = null;
		$this->subPhoto4->save();
	}

	protected function tearDown(): void
	{
		DB::table('face_suggestions')->delete();
		DB::table('faces')->delete();
		DB::table('persons')->delete();
		$this->resetSe();
		parent::tearDown();
	}

	private function photos(?User $viewer): TestResponse
	{
		$response = $viewer === null
			? $this->getJson('Person/' . $this->person->id . '/photos')
			: $this->actingAs($viewer)->getJson('Person/' . $this->person->id . '/photos');
		$this->assertOk($response);
		self::assertCount(2, $response->json('photos'));

		return $response;
	}

	// S-128-10, S-128-19
	public function testOtherUserGetsAgesOfDatedPhotos(): void
	{
		$ages = $this->photos($this->userMayUpload2)->json('person_ages');

		self::assertSame([$this->photo4->id => ['years' => 34, 'months' => null, 'is_approximate' => false]], $ages);
	}

	// S-128-06
	public function testGuestGetsNoAges(): void
	{
		self::assertSame([], $this->photos(null)->json('person_ages'));
	}

	// S-128-11
	public function testOtherUserGetsNoAgesWhenDisabledOrHidden(): void
	{
		Configs::set('ai_vision_face_age_display_enabled', '0');
		self::assertSame([], $this->photos($this->userMayUpload2)->json('person_ages'));

		Configs::set('ai_vision_face_age_display_enabled', '1');
		$this->person->is_age_hidden = true;
		$this->person->save();
		self::assertSame([], $this->photos($this->userMayUpload2)->json('person_ages'));
	}

	// S-128-13
	public function testLinkedUserAndAdminAlwaysGetAges(): void
	{
		Configs::set('ai_vision_face_age_display_enabled', '0');
		$this->person->is_age_hidden = true;
		$this->person->save();

		self::assertArrayHasKey($this->photo4->id, $this->photos($this->userMayUpload1)->json('person_ages'));
		self::assertArrayHasKey($this->photo4->id, $this->photos($this->admin)->json('person_ages'));
	}

	public function testNoBirthdateNoAges(): void
	{
		$this->person->birthdate = null;
		$this->person->save();

		self::assertSame([], $this->photos($this->admin)->json('person_ages'));
	}

	// S-128-22
	public function testQueryCountDoesNotDependOnBirthdates(): void
	{
		$with = $this->countQueries(fn () => $this->actingAs($this->userMayUpload2)->getJson('Person/' . $this->person->id . '/photos'));

		$this->person->birthdate = null;
		$this->person->save();
		Configs::set('ai_vision_face_age_display_enabled', '0');
		$without = $this->countQueries(fn () => $this->actingAs($this->userMayUpload2)->getJson('Person/' . $this->person->id . '/photos'));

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

	// FR-128-17, S-128-27
	public function testNoAgesWithoutSupporterEdition(): void
	{
		$this->resetSe();

		self::assertSame([], $this->photos($this->userMayUpload1)->json('person_ages'));
		self::assertSame([], $this->photos($this->admin)->json('person_ages'));
	}
}
