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
use Illuminate\Support\Facades\DB;
use Tests\Feature_v2\Base\BaseApiWithDataTest;

/**
 * Feature 128: birthdate on merge (FR-128-11, S-128-20, S-128-21).
 * Public face mode, so a logged-in user may merge an unlinked person away.
 */
class PersonMergeBirthdateTest extends BaseApiWithDataTest
{
	private Person $source;

	protected function setUp(): void
	{
		parent::setUp();
		// Birthdates and ages are a Supporter Edition feature (FR-128-17).
		$this->requireSe();

		Configs::set('ai_vision_enabled', '1');
		Configs::set('ai_vision_face_enabled', '1');
		Configs::set('ai_vision_face_permission_mode', 'public');

		$this->source = Person::factory()->with_name('Source')->with_birthdate('1990')->birthdate_hidden()->age_hidden()->create();
	}

	protected function tearDown(): void
	{
		DB::table('faces')->delete();
		DB::table('persons')->delete();
		$this->resetSe();
		parent::tearDown();
	}

	private function merge(Person $target): void
	{
		$this->assertCreated($this->postJson('Person/' . $target->id . '/merge', ['source_person_id' => $this->source->id]));
	}

	// S-128-20
	public function testTargetWithoutBirthdateTakesTheSourceOne(): void
	{
		$target = Person::factory()->with_name('Target')->create();

		$this->actingAs($this->admin);
		$this->merge($target);

		$target->refresh();
		self::assertSame('1990-01-01', $target->birthdate?->toDateString());
		self::assertTrue($target->is_birthdate_year_only);
		self::assertTrue($target->is_birthdate_hidden);
		self::assertTrue($target->is_age_hidden);
	}

	// S-128-20
	public function testTargetWithBirthdateKeepsIt(): void
	{
		$target = Person::factory()->with_name('Target')->with_birthdate('1985-06-01')->create();

		$this->actingAs($this->admin);
		$this->merge($target);

		$target->refresh();
		self::assertSame('1985-06-01', $target->birthdate?->toDateString());
		self::assertFalse($target->is_birthdate_year_only);
		self::assertFalse($target->is_birthdate_hidden);
		self::assertFalse($target->is_age_hidden);
	}

	public function testLinkedUserMergingIntoOwnPersonTakesTheBirthdate(): void
	{
		$target = Person::factory()->with_name('Target')->linked_to($this->userMayUpload1)->create();

		$this->actingAs($this->userMayUpload1);
		$this->merge($target);

		self::assertSame('1990-01-01', $target->refresh()->birthdate?->toDateString());
	}

	// S-128-21: the caller may not change the target's birthdate.
	public function testUserWhoMayNotEditTheTargetBirthdateLeavesItUnchanged(): void
	{
		$target = Person::factory()->with_name('Target')->linked_to($this->userMayUpload2)->create();

		$this->actingAs($this->userMayUpload1);
		$this->merge($target);

		$target->refresh();
		self::assertNull($target->birthdate);
		self::assertFalse($target->is_birthdate_hidden);
		self::assertFalse($target->is_age_hidden);
		self::assertNull(Person::query()->find($this->source->id));
	}

	// FR-128-17, S-128-29: stored birthdates are kept without SE, and a merge carries them.
	public function testMergeWithoutSupporterEditionStillCarriesTheBirthdate(): void
	{
		$target = Person::factory()->with_name('Target')->create();
		$this->resetSe();

		$this->actingAs($this->admin);
		$this->merge($target);

		self::assertSame('1990-01-01', $target->refresh()->birthdate?->toDateString());
	}
}
