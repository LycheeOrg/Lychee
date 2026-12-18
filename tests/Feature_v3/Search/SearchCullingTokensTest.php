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

namespace Tests\Feature_v3\Search;

use App\Constants\PhotoAlbum as PA;
use App\Enum\CullStatus;
use App\Models\AccessPermission;
use App\Models\Album;
use App\Models\Configs;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Feature_v3\Base\BaseApiWithDataTest;
use Tests\Traits\RequirePro;

/**
 * Feature 129, FR-129-17, NFR-129-06, S-129-16, S-129-19, T-129-28: the
 * `label:` and `cull:` search tokens, on the joined `photo_album` row
 * (Q-129-31 A) of albums whose values the viewer receives (Q-129-32).
 */
class SearchCullingTokensTest extends BaseApiWithDataTest
{
	use RequirePro;

	protected function setUp(): void
	{
		parent::setUp();
		// FR-129-21: culling is off by default (Q-129-42).
		Configs::set('culling_enabled', true);
		$this->requirePro();
		DB::table(PA::PHOTO_ALBUM)->where(PA::PHOTO_ID, '=', $this->photo1->id)->where(PA::ALBUM_ID, '=', $this->album1->id)
			->update(['colour_label' => 'red', 'cull_status' => CullStatus::PICKED->value]);
	}

	protected function tearDown(): void
	{
		Configs::set('culling_enabled', false);
		Configs::set('culling_visibility', 'editor');
		$this->resetPro();
		parent::tearDown();
	}

	public function testEditorFindsTheLabelledPhoto(): void
	{
		self::assertSame([$this->photo1->id], $this->v3Ids($this->userMayUpload1, 'label:red'));
		self::assertSame([$this->photo1->id], $this->v3Ids($this->userMayUpload1, 'cull:picked'));
		self::assertSame([], $this->v3Ids($this->userMayUpload1, 'label:blue'));
	}

	public function testCombinesWithOtherTokens(): void
	{
		self::assertSame([$this->photo1->id], $this->v3Ids($this->userMayUpload1, 'label:red cull:picked'));
		self::assertSame([], $this->v3Ids($this->userMayUpload1, 'label:red cull:rejected'));
	}

	public function testVisitorsAndHighlightOnlyUsersFindNothing(): void
	{
		$viewer = User::factory()->create();
		AccessPermission::factory()->for_user($viewer)->for_album($this->album1)->visible()->grants_full_photo()->create(['grants_highlight' => true]);

		self::assertSame([], $this->v3Ids($viewer, 'label:red'));
	}

	/**
	 * Q-129-32 B: the cull right does not show the values; `authenticated` does.
	 */
	public function testCullGrantHolderFindsItOnlyWhenTheLevelShowsIt(): void
	{
		$culler = User::factory()->create();
		AccessPermission::factory()->for_user($culler)->for_album($this->album1)->visible()->grants_full_photo()->create(['grants_cull' => true]);

		self::assertSame([], $this->v3Ids($culler, 'label:red'));

		Configs::set('culling_visibility', 'authenticated');
		self::assertSame([$this->photo1->id], $this->v3Ids($culler, 'label:red'));
	}

	/**
	 * Q-129-31 A: several culling tokens hold on one album row.
	 */
	public function testTokensHoldOnTheSameAlbumRow(): void
	{
		$y = $this->secondAlbumHoldingPhoto1();
		DB::table(PA::PHOTO_ALBUM)->where(PA::PHOTO_ID, '=', $this->photo1->id)->where(PA::ALBUM_ID, '=', $this->album1->id)->update(['cull_status' => CullStatus::UNFLAGGED->value]);
		DB::table(PA::PHOTO_ALBUM)->where(PA::PHOTO_ID, '=', $this->photo1->id)->where(PA::ALBUM_ID, '=', $y->id)->update(['cull_status' => CullStatus::PICKED->value]);

		self::assertSame([], $this->v3Ids($this->userMayUpload1, 'label:red cull:picked'));
	}

	/**
	 * Q-129-31 A: album-scoped search only matches values stored in its subtree.
	 */
	public function testAlbumScopedSearchMatchesValuesInItsSubtreeOnly(): void
	{
		$y = $this->secondAlbumHoldingPhoto1();

		self::assertSame([], $this->v3Ids($this->userMayUpload1, 'label:red', $y->id));
		self::assertSame([$this->photo1->id], $this->v3Ids($this->userMayUpload1, 'label:red', $this->album1->id));
	}

	public function testLockedAlbumNeedsUnlockingFirst(): void
	{
		Configs::set('culling_visibility', 'authenticated');
		DB::table(PA::PHOTO_ALBUM)->where(PA::PHOTO_ID, '=', $this->photo4->id)->where(PA::ALBUM_ID, '=', $this->album4->id)->update(['colour_label' => 'red']);
		AccessPermission::query()->where('id', '=', $this->perm4->id)->update(['grants_cull' => true, 'password' => Hash::make('secret')]);

		self::assertNotContains($this->photo4->id, $this->v3Ids($this->userNoUpload, 'label:red'));
	}

	public function testInvalidValueIsRefused(): void
	{
		$response = $this->actingAs($this->userMayUpload1)->getJsonV3('Search/Photos', ['terms' => base64_encode('label:orange')]);
		$this->assertUnprocessable($response);
	}

	/**
	 * Feature 132, FR-132-17: `label:purple` finds purple photos.
	 */
	public function testPurpleToken(): void
	{
		DB::table(PA::PHOTO_ALBUM)->where(PA::PHOTO_ID, '=', $this->photo1->id)->where(PA::ALBUM_ID, '=', $this->album1->id)
			->update(['colour_label' => 'purple']);
		self::assertSame([$this->photo1->id], $this->v3Ids($this->userMayUpload1, 'label:purple'));
		self::assertSame([], $this->v3Ids($this->userMayUpload1, 'label:red'));
	}

	public function testUnflaggedIsNotACullToken(): void
	{
		$response = $this->actingAs($this->userMayUpload1)->getJsonV3('Search/Photos', ['terms' => base64_encode('cull:unflagged')]);
		$this->assertUnprocessable($response);
	}

	public function testV2SearchKnowsTheTokens(): void
	{
		$response = $this->actingAs($this->userMayUpload1)->getJsonWithData('Search', ['album_id' => null, 'terms' => base64_encode('label:red')]);
		$this->assertOk($response);
		self::assertSame([$this->photo1->id], array_column($response->json('photos'), 'id'));
	}

	/**
	 * Q-129-28: the tokens search the stored values on every edition.
	 */
	public function testWithoutProTheTokenStillSearches(): void
	{
		$this->resetPro();

		self::assertSame([$this->photo1->id], $this->v3Ids($this->userMayUpload1, 'label:red'));
		$response = $this->actingAs($this->userMayUpload1)->getJsonV3('Search/Photos', ['terms' => base64_encode('label:orange')]);
		$this->assertUnprocessable($response);
	}

	/**
	 * @return string[]
	 */
	private function v3Ids(User $user, string $terms, ?string $album_id = null): array
	{
		$response = $this->actingAs($user)->getJsonV3('Search/Photos', array_filter(['terms' => base64_encode($terms), 'album_id' => $album_id]));
		$this->assertOk($response);

		return $response->json('ids');
	}

	/**
	 * A root album of the owner that also holds photo1, without a label.
	 */
	private function secondAlbumHoldingPhoto1(): Album
	{
		$y = Album::factory()->as_root()->owned_by($this->userMayUpload1)->create();
		$this->photo1->albums()->attach($y->id);

		return $y;
	}
}
