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
use Illuminate\Support\Facades\DB;
use Tests\Feature_v2\Base\BaseApiWithDataTest;

class FaceDismissTest extends BaseApiWithDataTest
{
	private Face $face1;
	private Face $face2;

	protected function setUp(): void
	{
		parent::setUp();

		Configs::set('ai_vision_enabled', '1');
		Configs::set('ai_vision_face_enabled', '1');
		Configs::set('ai_vision_face_permission_mode', 'public');

		$this->face1 = Face::factory()->for_photo($this->photo1)->create();
		$this->face2 = Face::factory()->for_photo($this->photo1)->create();
	}

	protected function tearDown(): void
	{
		DB::table('face_suggestions')->delete();
		DB::table('faces')->delete();
		DB::table('persons')->delete();
		parent::tearDown();
	}

	// ── TOGGLE DISMISSED ────────────────────────────────────────

	public function testToggleDismissedByPhotoOwner(): void
	{
		$response = $this->actingAs($this->userMayUpload1)->patchJson('Face/' . $this->face1->id);
		$this->assertOk($response);
		self::assertTrue($response->json('is_dismissed'));
		self::assertEquals(1, $this->photo1->refresh()->face_count);

		// Toggle back
		$response = $this->actingAs($this->userMayUpload1)->patchJson('Face/' . $this->face1->id);
		$this->assertOk($response);
		self::assertFalse($response->json('is_dismissed'));
		self::assertEquals(2, $this->photo1->refresh()->face_count);
	}

	// ── Explicit value (Feature 093, API-093-02, Q-093-12) ─────

	public function testExplicitTrueIsIdempotent(): void
	{
		$url = 'Face/' . $this->face1->id;
		$this->assertOk($this->actingAs($this->userMayUpload1)->patchJson($url, ['is_dismissed' => true]));
		$response = $this->actingAs($this->userMayUpload1)->patchJson($url, ['is_dismissed' => true]);
		$this->assertOk($response);
		self::assertTrue($response->json('is_dismissed'));
		self::assertTrue(Face::query()->findOrFail($this->face1->id)->is_dismissed);
	}

	public function testExplicitFalseRestores(): void
	{
		$url = 'Face/' . $this->face1->id;
		$this->assertOk($this->actingAs($this->userMayUpload1)->patchJson($url, ['is_dismissed' => true]));
		$response = $this->actingAs($this->userMayUpload1)->patchJson($url, ['is_dismissed' => false]);
		$this->assertOk($response);
		self::assertFalse($response->json('is_dismissed'));
		$response = $this->actingAs($this->userMayUpload1)->patchJson($url, ['is_dismissed' => false]);
		self::assertFalse($response->json('is_dismissed'));
	}

	public function testExplicitTrueClearsPerson(): void
	{
		$person = Person::factory()->create();
		$this->face1->person_id = $person->id;
		$this->face1->save();
		$response = $this->actingAs($this->userMayUpload1)->patchJson('Face/' . $this->face1->id, ['is_dismissed' => true]);
		$this->assertOk($response);
		self::assertNull($response->json('person_id'));
		self::assertNull(Person::query()->find($person->id));
	}

	public function testNonBooleanValueIsRejected(): void
	{
		$response = $this->actingAs($this->userMayUpload1)->patchJson('Face/' . $this->face1->id, ['is_dismissed' => 'maybe']);
		$this->assertUnprocessable($response);
	}

	public function testToggleDismissedByNonOwnerForbidden(): void
	{
		$response = $this->actingAs($this->userMayUpload2)->patchJson('Face/' . $this->face1->id);
		$this->assertForbidden($response);
	}

	public function testToggleDismissedByAdmin(): void
	{
		$response = $this->actingAs($this->admin)->patchJson('Face/' . $this->face1->id);
		$this->assertOk($response);
		self::assertTrue($response->json('is_dismissed'));
	}

	public function testToggleDismissedAsGuestUnauthorized(): void
	{
		$response = $this->patchJson('Face/' . $this->face1->id);
		$this->assertUnauthorized($response);
	}

	// ── DESTROY DISMISSED ───────────────────────────────────────

	public function testDestroyDismissedAsAdmin(): void
	{
		// Dismiss some faces first
		$this->face1->is_dismissed = true;
		$this->face1->save();

		$response = $this->actingAs($this->admin)->deleteJson('Face/dismissed');
		$this->assertOk($response);
		self::assertEquals(1, $response->json('deleted_count'));

		// face1 should be deleted, face2 should still exist
		self::assertNull(Face::find($this->face1->id));
		self::assertNotNull(Face::find($this->face2->id));
	}

	public function testDestroyDismissedAsUserForbidden(): void
	{
		$response = $this->actingAs($this->userMayUpload1)->deleteJson('Face/dismissed');
		$this->assertForbidden($response);
	}

	public function testDestroyDismissedAsGuestUnauthorized(): void
	{
		$response = $this->deleteJson('Face/dismissed');
		$this->assertUnauthorized($response);
	}

	public function testDestroyDismissedNoneToDelete(): void
	{
		$response = $this->actingAs($this->admin)->deleteJson('Face/dismissed');
		$this->assertOk($response);
		self::assertEquals(0, $response->json('deleted_count'));
	}
}
