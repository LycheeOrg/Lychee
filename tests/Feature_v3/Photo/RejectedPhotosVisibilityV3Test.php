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

namespace Tests\Feature_v3\Photo;

use App\Constants\PhotoAlbum as PA;
use App\Enum\CullStatus;
use App\Enum\RejectedPhotosVisibility;
use App\Jobs\RecomputeAlbumStatsJob;
use App\Models\AccessPermission;
use App\Models\Album;
use App\Models\Configs;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\Feature_v3\Base\BaseApiWithDataTest;
use Tests\Traits\RequirePro;

/**
 * Feature 129, FR-129-18, ADR-129-03, S-129-21, S-129-24, S-129-25, S-129-27,
 * S-129-33, T-129-26, T-129-40: rejected photos hidden in their album.
 *
 * The instance setting hides rejects (Q-129-22); photo1 is rejected in album1
 * and also sits, not rejected, in album Y. Both albums are public, and the
 * logged-in viewer may access both without editing them. Visitors are guests
 * (Q-129-33); `hidden_from_everyone` also hides the rejects from whoever does
 * not receive the culling values (`culling_visibility`, default `editor`).
 */
class RejectedPhotosVisibilityV3Test extends BaseApiWithDataTest
{
	use RequirePro;

	private User $viewer;
	private Album $y;

	protected function setUp(): void
	{
		parent::setUp();
		// FR-129-21: culling is off by default (Q-129-42).
		Configs::set('culling_enabled', true);
		$this->requirePro();
		$this->viewer = User::factory()->create();
		$this->y = Album::factory()->as_root()->owned_by($this->userMayUpload1)->create();
		$this->photo1->albums()->attach($this->y->id);
		foreach ([$this->album1, $this->y] as $album) {
			AccessPermission::factory()->public()->visible()->for_album($album)->create();
			AccessPermission::factory()->for_user($this->viewer)->for_album($album)->visible()->create();
		}
		DB::table(PA::PHOTO_ALBUM)->where(PA::PHOTO_ID, '=', $this->photo1->id)->where(PA::ALBUM_ID, '=', $this->album1->id)->update(['cull_status' => CullStatus::REJECTED->value]);
	}

	protected function tearDown(): void
	{
		Configs::set('culling_enabled', false);
		Configs::set('rejected_photos_visibility', RejectedPhotosVisibility::SHOWN->value);
		Configs::set('culling_visibility', 'editor');
		$this->resetPro();
		parent::tearDown();
	}

	public function testGuestDoesNotGetTheRejectInItsAlbum(): void
	{
		$this->setMode('hidden_from_visitors');

		self::assertNotContains($this->photo1->id, $this->ratioIds(null, $this->album1));
		self::assertContains($this->photo1b->id, $this->ratioIds(null, $this->album1));
		self::assertNotContains($this->photo1->id, $this->v2Ids(null, $this->album1));
		self::assertSame(1, array_sum($this->bucketCounts(null, $this->album1)));
	}

	/**
	 * Q-129-33: visitors are guests, whatever the logged-in user's rights.
	 */
	public function testLoggedInViewerGetsTheRejectWhenHiddenFromVisitors(): void
	{
		$this->setMode('hidden_from_visitors');

		self::assertContains($this->photo1->id, $this->ratioIds($this->viewer, $this->album1));
		self::assertContains($this->photo1->id, $this->v2Ids($this->viewer, $this->album1));
	}

	public function testDirectRequestForTheRejectDoesNotReturnIt(): void
	{
		$this->setMode('hidden_from_visitors');

		Auth::logout();
		$response = $this->getJsonV3("Albums/{$this->album1->id}/Photos", ['photo_ids' => [$this->photo1->id]]);
		$this->assertOk($response);
		self::assertSame([], $response->json('ids'));
	}

	public function testGuestStillSeesThePhotoElsewhere(): void
	{
		$this->setMode('hidden_from_visitors');

		self::assertContains($this->photo1->id, $this->ratioIds(null, $this->y));
		self::assertContains($this->photo1->id, $this->v2Ids(null, $this->y));
	}

	public function testEditorGetsTheRejectInBothModes(): void
	{
		foreach (['hidden_from_visitors', 'hidden_from_everyone'] as $mode) {
			$this->setMode($mode);
			self::assertContains($this->photo1->id, $this->ratioIds($this->userMayUpload1, $this->album1), $mode);
		}
	}

	/**
	 * The browser can only hide a reject it can identify: whoever does not
	 * receive the culling values does not get the reject.
	 */
	public function testHiddenFromEveryoneHidesFromWhoeverDoesNotReceiveTheValues(): void
	{
		$this->setMode('hidden_from_everyone');

		self::assertNotContains($this->photo1->id, $this->ratioIds(null, $this->album1));
		self::assertNotContains($this->photo1->id, $this->ratioIds($this->viewer, $this->album1));

		Configs::set('culling_visibility', 'authenticated');
		self::assertContains($this->photo1->id, $this->ratioIds($this->viewer, $this->album1));
		self::assertNotContains($this->photo1->id, $this->ratioIds(null, $this->album1));
	}

	public function testShownShowsEverything(): void
	{
		$this->setMode('shown');
		self::assertContains($this->photo1->id, $this->ratioIds(null, $this->album1));
	}

	/**
	 * `num_photos` counts the reject whatever the setting (Q-129-22).
	 */
	public function testStoredCountIncludesTheReject(): void
	{
		foreach (['hidden_from_visitors', 'hidden_from_everyone', 'shown'] as $mode) {
			$this->setMode($mode);
			new RecomputeAlbumStatsJob($this->album1->id, false)->handle();
			self::assertSame(2, (int) DB::table('albums')->where('id', '=', $this->album1->id)->value('num_photos'), $mode);
		}
	}

	/**
	 * Q-129-28: hiding does not depend on the edition.
	 */
	public function testWithoutProRejectsAreStillHidden(): void
	{
		$this->setMode('hidden_from_visitors');
		$this->resetPro();

		self::assertNotContains($this->photo1->id, $this->ratioIds(null, $this->album1));
		self::assertContains($this->photo1->id, $this->ratioIds($this->userMayUpload1, $this->album1));
		new RecomputeAlbumStatsJob($this->album1->id, false)->handle();
		self::assertSame(2, (int) DB::table('albums')->where('id', '=', $this->album1->id)->value('num_photos'));
	}

	private function setMode(string $mode): void
	{
		Configs::set('rejected_photos_visibility', $mode);
	}

	private function as(?User $user): void
	{
		if ($user === null) {
			Auth::logout();

			return;
		}
		$this->actingAs($user);
	}

	/**
	 * @return string[]
	 */
	private function ratioIds(?User $user, Album $album): array
	{
		$this->as($user);
		$response = $this->getJsonV3("Albums/{$album->id}/Photos");
		$this->assertOk($response);

		return $response->json('ids');
	}

	/**
	 * @return string[]
	 */
	private function v2Ids(?User $user, Album|string $album): array
	{
		$this->as($user);
		$response = $this->getJsonWithData('Album::photos', ['album_id' => is_string($album) ? $album : $album->id]);
		$this->assertOk($response);

		return array_column($response->json('photos'), 'id');
	}

	/**
	 * @return int[]
	 */
	private function bucketCounts(?User $user, Album $album): array
	{
		$this->as($user);
		$response = $this->getJsonV3("Albums/{$album->id}/Photos/buckets");
		$this->assertOk($response);

		return $response->json('counts');
	}
}
