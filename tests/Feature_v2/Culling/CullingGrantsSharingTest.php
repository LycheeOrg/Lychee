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

namespace Tests\Feature_v2\Culling;

use App\Models\AccessPermission;
use App\Models\Album;
use App\Models\Configs;
use App\Models\User;
use Tests\Feature_v2\Base\BaseApiWithDataTest;
use Tests\Traits\RequirePro;

/**
 * Feature 129, FR-129-07, S-129-22, T-129-10: giving `grants_highlight` and
 * `grants_cull` through sharing and the protection policy.
 */
class CullingGrantsSharingTest extends BaseApiWithDataTest
{
	use RequirePro;

	protected function setUp(): void
	{
		parent::setUp();
		// FR-129-21: culling is off by default (Q-129-42).
		Configs::set('culling_enabled', true);
	}

	protected function tearDown(): void
	{
		Configs::set('culling_enabled', false);
		$this->resetPro();
		parent::tearDown();
	}

	public function testAddSharingStoresBothGrants(): void
	{
		$this->requirePro();
		$response = $this->actingAs($this->userMayUpload1)->postJson('Sharing', $this->addPayload($this->album1, ['grants_highlight' => true, 'grants_cull' => true]));
		$this->assertOk($response);

		$perm = $this->permOf($this->album1, $this->userNoUpload);
		self::assertTrue($perm->grants_highlight);
		self::assertTrue($perm->grants_cull);
	}

	public function testAddSharingWithoutTheFieldsIsRefused(): void
	{
		$response = $this->actingAs($this->userMayUpload1)->postJson('Sharing', $this->withoutGrants($this->addPayload($this->album1)));
		$this->assertUnprocessable($response);
		$response->assertJsonValidationErrors(['grants_highlight', 'grants_cull']);
	}

	public function testAddCullGrantOnNonProIsRefused(): void
	{
		$response = $this->actingAs($this->userMayUpload1)->postJson('Sharing', $this->addPayload($this->album1, ['grants_cull' => true]));
		$this->assertUnprocessable($response);
		$response->assertJsonValidationErrors(['grants_cull']);

		$response = $this->actingAs($this->userMayUpload1)->postJson('Sharing', $this->addPayload($this->album1, ['grants_highlight' => true, 'grants_cull' => false]));
		$this->assertOk($response);
	}

	public function testEditWithoutTheFieldsIsRefused(): void
	{
		AccessPermission::query()->where('id', '=', $this->perm1->id)->update(['grants_highlight' => true, 'grants_cull' => true]);

		$response = $this->actingAs($this->userMayUpload1)->patchJson('Sharing', $this->withoutGrants($this->editPayload($this->perm1->id)));
		$this->assertUnprocessable($response);
		$response->assertJsonValidationErrors(['grants_highlight', 'grants_cull']);

		$perm = $this->perm1->fresh();
		self::assertTrue($perm->grants_highlight);
		self::assertTrue($perm->grants_cull);
	}

	public function testEditChangesThem(): void
	{
		$this->requirePro();
		$response = $this->actingAs($this->userMayUpload1)->patchJson('Sharing', $this->editPayload($this->perm1->id, ['grants_highlight' => true, 'grants_cull' => true]));
		$this->assertOk($response);
		self::assertTrue($this->perm1->fresh()->grants_cull);

		$response = $this->actingAs($this->userMayUpload1)->patchJson('Sharing', $this->editPayload($this->perm1->id, ['grants_highlight' => false, 'grants_cull' => false]));
		$this->assertOk($response);
		self::assertFalse($this->perm1->fresh()->grants_highlight);
		self::assertFalse($this->perm1->fresh()->grants_cull);
	}

	public function testEditOnNonProRefusesCullEvenStoredAndClearsIt(): void
	{
		$response = $this->actingAs($this->userMayUpload1)->patchJson('Sharing', $this->editPayload($this->perm1->id, ['grants_cull' => true]));
		$this->assertUnprocessable($response);
		$response->assertJsonValidationErrors(['grants_cull']);

		// Pro lapsed: a stored cull grant is not kept (Q-129-25).
		AccessPermission::query()->where('id', '=', $this->perm1->id)->update(['grants_cull' => true]);
		$response = $this->actingAs($this->userMayUpload1)->patchJson('Sharing', $this->editPayload($this->perm1->id, ['grants_cull' => true]));
		$this->assertUnprocessable($response);
		$response->assertJsonValidationErrors(['grants_cull']);

		$response = $this->actingAs($this->userMayUpload1)->patchJson('Sharing', $this->editPayload($this->perm1->id, ['grants_cull' => false]));
		$this->assertOk($response);
		self::assertFalse($this->perm1->fresh()->grants_cull);
	}

	public function testGivingEitherGrantNeedsTheEditRight(): void
	{
		$this->requirePro();
		$sharer = User::factory()->may_share()->create();
		$album = Album::factory()->as_root()->owned_by($sharer)->create();

		foreach (['grants_highlight', 'grants_cull'] as $grant) {
			$response = $this->actingAs($sharer)->postJson('Sharing', $this->addPayload($album, [$grant => true]));
			$this->assertUnprocessable($response);
			$response->assertJsonValidationErrors([$grant]);
		}
	}

	public function testPropagateCopiesBothGrants(): void
	{
		AccessPermission::query()->where('id', '=', $this->perm1->id)->update(['grants_highlight' => true, 'grants_cull' => true]);

		$response = $this->actingAs($this->userMayUpload1)->putJson('Sharing', ['album_id' => $this->album1->id, 'shall_override' => true]);
		$this->assertNoContent($response);

		$perm = $this->permOf($this->subAlbum1, $this->userMayUpload2);
		self::assertTrue($perm->grants_highlight);
		self::assertTrue($perm->grants_cull);
	}

	public function testProtectionPolicySetsGuestGrants(): void
	{
		$this->requirePro();
		$response = $this->actingAs($this->userMayUpload1)->postJson('Album::updateProtectionPolicy', $this->policyPayload($this->album1, ['grants_highlight' => true, 'grants_cull' => true]));
		$this->assertCreated($response);
		$response->assertJsonPath('grants_highlight', true);
		$response->assertJsonPath('grants_cull', true);

		$public = $this->publicPermOf($this->album1);
		self::assertTrue($public->grants_highlight);
		self::assertTrue($public->grants_cull);

		$response = $this->actingAs($this->userMayUpload1)->postJson('Album::updateProtectionPolicy', $this->policyPayload($this->album1));
		$this->assertCreated($response);
		$response->assertJsonPath('grants_highlight', false);
		$response->assertJsonPath('grants_cull', false);

		$public = $this->publicPermOf($this->album1);
		self::assertFalse($public->grants_highlight);
		self::assertFalse($public->grants_cull);
	}

	public function testProtectionPolicyWithoutTheFieldsIsRefused(): void
	{
		$response = $this->actingAs($this->userMayUpload1)->postJson('Album::updateProtectionPolicy', $this->withoutGrants($this->policyPayload($this->album1)));
		$this->assertUnprocessable($response);
		$response->assertJsonValidationErrors(['grants_highlight', 'grants_cull']);
	}

	public function testBulkAlbumEditKeepsTheGuestGrants(): void
	{
		$this->requirePro();
		$response = $this->actingAs($this->userMayUpload1)->postJson('Album::updateProtectionPolicy', $this->policyPayload($this->album1, ['grants_highlight' => true, 'grants_cull' => true]));
		$this->assertCreated($response);

		$response = $this->actingAs($this->admin)->patchJson('BulkAlbumEdit', ['album_ids' => [$this->album1->id], 'grants_download' => true]);
		$this->assertNoContent($response);

		$public = $this->publicPermOf($this->album1);
		self::assertTrue($public->grants_download);
		self::assertTrue($public->grants_highlight);
		self::assertTrue($public->grants_cull);
	}

	public function testProtectionPolicyOnNonProRefusesAStoredGuestCullAndClearsIt(): void
	{
		$response = $this->actingAs($this->userMayUpload1)->postJson('Album::updateProtectionPolicy', $this->policyPayload($this->album1));
		$this->assertCreated($response);
		AccessPermission::query()->where('id', '=', $this->publicPermOf($this->album1)->id)->update(['grants_cull' => true]);

		// Pro lapsed: a stored guest cull grant is not kept (Q-129-25).
		$response = $this->actingAs($this->userMayUpload1)->postJson('Album::updateProtectionPolicy', $this->policyPayload($this->album1, ['grants_cull' => true]));
		$this->assertUnprocessable($response);
		$response->assertJsonValidationErrors(['grants_cull']);

		$response = $this->actingAs($this->userMayUpload1)->postJson('Album::updateProtectionPolicy', $this->policyPayload($this->album1, ['grants_cull' => false]));
		$this->assertCreated($response);
		self::assertFalse($this->publicPermOf($this->album1)->grants_cull);
	}

	public function testProtectionPolicyRefusesGuestCullOnNonPro(): void
	{
		$response = $this->actingAs($this->userMayUpload1)->postJson('Album::updateProtectionPolicy', $this->policyPayload($this->album1, ['grants_cull' => true]));
		$this->assertUnprocessable($response);
		$response->assertJsonValidationErrors(['grants_cull']);
	}

	/**
	 * @param array<string,bool> $grants
	 *
	 * @return array<string,mixed>
	 */
	private function addPayload(Album $album, array $grants = []): array
	{
		return array_merge([
			'user_ids' => [$this->userNoUpload->id],
			'group_ids' => [],
			'album_ids' => [$album->id],
			'grants_edit' => false,
			'grants_move' => false,
			'grants_delete' => false,
			'grants_download' => false,
			'grants_full_photo_access' => false,
			'grants_upload' => false,
			'grants_highlight' => false,
			'grants_cull' => false,
		], $grants);
	}

	/**
	 * @param array<string,bool> $grants
	 *
	 * @return array<string,mixed>
	 */
	private function editPayload(int $perm_id, array $grants = []): array
	{
		return array_merge([
			'perm_id' => $perm_id,
			'grants_edit' => true,
			'grants_move' => true,
			'grants_delete' => true,
			'grants_download' => true,
			'grants_full_photo_access' => true,
			'grants_upload' => true,
			'grants_highlight' => false,
			'grants_cull' => false,
		], $grants);
	}

	/**
	 * @param array<string,bool> $grants
	 *
	 * @return array<string,mixed>
	 */
	private function policyPayload(Album $album, array $grants = []): array
	{
		return array_merge([
			'album_id' => $album->id,
			'is_public' => true,
			'is_link_required' => false,
			'is_nsfw' => false,
			'grants_download' => false,
			'grants_upload' => false,
			'grants_full_photo_access' => false,
			'grants_highlight' => false,
			'grants_cull' => false,
		], $grants);
	}

	/**
	 * @param array<string,mixed> $payload
	 *
	 * @return array<string,mixed>
	 */
	private function withoutGrants(array $payload): array
	{
		unset($payload['grants_highlight'], $payload['grants_cull']);

		return $payload;
	}

	private function permOf(Album $album, User $user): AccessPermission
	{
		return AccessPermission::query()->where('base_album_id', '=', $album->id)->where('user_id', '=', $user->id)->firstOrFail();
	}

	private function publicPermOf(Album $album): AccessPermission
	{
		return AccessPermission::query()->where('base_album_id', '=', $album->id)->whereNull('user_id')->whereNull('user_group_id')->firstOrFail();
	}
}
