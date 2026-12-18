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

namespace Tests\AssistedVision\Face;

use App\Models\Configs;
use App\Models\Face;
use App\Models\Person;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Feature_v2\Base\BaseApiWithDataTest;

/**
 * Feature 128: age on faces in `GET /Photo/{id}/faces` (FR-128-06 … FR-128-08, ADR-128-01).
 * photo4 is in a public album, so every viewer may read its faces in public face mode.
 */
class PhotoFacesAgeTest extends BaseApiWithDataTest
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

		// Linked to userMayUpload1; userMayUpload2 is "another logged-in user".
		$this->person = Person::factory()->with_name('Alice')->with_birthdate('1990-03-12')->linked_to($this->userMayUpload1)->create();
		Face::factory()->for_photo($this->photo4)->for_person($this->person)->create();
		// 00:30 in Paris is still 11 March in UTC: the photo's own time zone decides (FR-128-08).
		$this->takenAt('2024-03-12 00:30:00');
	}

	protected function tearDown(): void
	{
		DB::table('face_suggestions')->delete();
		DB::table('faces')->delete();
		DB::table('persons')->delete();
		$this->resetSe();
		parent::tearDown();
	}

	private function takenAt(?string $local): void
	{
		$this->photo4->taken_at = $local === null ? null : Carbon::parse($local, 'Europe/Paris');
		$this->photo4->save();
	}

	/**
	 * @return array<string,mixed>|null age of Alice's face
	 */
	private function age(?User $viewer): ?array
	{
		$response = $this->faces($viewer);
		$face = collect($response->json('faces'))->firstWhere('person_id', $this->person->id);
		self::assertNotNull($face);

		return $face['person_age'];
	}

	private function faces(?User $viewer): TestResponse
	{
		$response = $viewer === null
			? $this->getJson('Photo/' . $this->photo4->id . '/faces')
			: $this->actingAs($viewer)->getJson('Photo/' . $this->photo4->id . '/faces');
		$this->assertOk($response);

		return $response;
	}

	// S-128-10
	public function testOtherUserSeesAgeOnTakenDate(): void
	{
		self::assertSame(['years' => 34, 'months' => null, 'is_approximate' => false], $this->age($this->userMayUpload2));
	}

	public function testUnassignedFaceHasNoAge(): void
	{
		$unassigned = Face::factory()->for_photo($this->photo4)->create();

		$faces = collect($this->faces($this->admin)->json('faces'))->keyBy('id');

		self::assertNull($faces[$unassigned->id]['person_age']);
	}

	// S-128-06
	public function testGuestNeverSeesAge(): void
	{
		self::assertNull($this->age(null));
	}

	// S-128-11
	public function testOtherUserNoAgeWhenDisabledOrHidden(): void
	{
		Configs::set('ai_vision_face_age_display_enabled', '0');
		self::assertNull($this->age($this->userMayUpload2));

		Configs::set('ai_vision_face_age_display_enabled', '1');
		$this->person->is_age_hidden = true;
		$this->person->save();
		self::assertNull($this->age($this->userMayUpload2));
	}

	// S-128-12: the birthdate switches do not hide the age.
	public function testBirthdateHiddenAgeShown(): void
	{
		$this->person->is_birthdate_hidden = true;
		$this->person->save();

		self::assertSame(34, $this->age($this->userMayUpload2)['years'] ?? null);
	}

	// S-128-13
	public function testLinkedUserAndAdminAlwaysSeeAge(): void
	{
		Configs::set('ai_vision_face_age_display_enabled', '0');
		$this->person->is_age_hidden = true;
		$this->person->save();

		self::assertSame(34, $this->age($this->userMayUpload1)['years'] ?? null);
		self::assertSame(34, $this->age($this->admin)['years'] ?? null);
	}

	public function testYearOnlyBirthdate(): void
	{
		$this->person->birthdate = Carbon::parse('1990-01-01');
		$this->person->is_birthdate_year_only = true;
		$this->person->save();

		self::assertSame(['years' => 34, 'months' => null, 'is_approximate' => true], $this->age($this->admin));
	}

	// S-128-19
	public function testPhotoWithoutTakenDateHasNoAge(): void
	{
		$this->takenAt(null);

		self::assertNull($this->age($this->admin));
	}

	// S-128-18
	public function testPhotoBeforeBirthHasNoAge(): void
	{
		$this->takenAt('1989-07-01 12:00:00');

		self::assertNull($this->age($this->admin));
	}

	public function testPersonWithoutBirthdateHasNoAge(): void
	{
		$this->person->birthdate = null;
		$this->person->save();

		self::assertNull($this->age($this->admin));
	}

	// S-128-22
	public function testQueryCountDoesNotDependOnBirthdates(): void
	{
		$with = $this->countQueries(fn () => $this->actingAs($this->userMayUpload2)->getJson('Photo/' . $this->photo4->id . '/faces'));

		$this->person->birthdate = null;
		$this->person->save();
		Configs::set('ai_vision_face_age_display_enabled', '0');
		$without = $this->countQueries(fn () => $this->actingAs($this->userMayUpload2)->getJson('Photo/' . $this->photo4->id . '/faces'));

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
	public function testNoAgeWithoutSupporterEdition(): void
	{
		$this->resetSe();

		self::assertNull($this->age($this->userMayUpload1));
		self::assertNull($this->age($this->admin));
	}
}
