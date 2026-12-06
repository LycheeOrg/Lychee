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
use App\Jobs\RecomputeAlbumStatsJob;
use App\Models\AccessPermission;
use App\Models\Album;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Feature_v3\Base\BaseApiWithDataTest;
use Tests\Traits\RequirePro;

/**
 * Feature 129, FR-129-18, ADR-129-03, S-129-21, S-129-24, S-129-25, S-129-27,
 * T-129-26: rejected photos hidden from visitors in their album.
 *
 * Album1 hides rejects; photo1 is rejected there and also sits in album Y,
 * which does not hide anything. The viewer sees album1 and Y.
 */
class RejectedPhotosVisibilityV3Test extends BaseApiWithDataTest
{
	use RequirePro;

	private User $viewer;
	private Album $y;

	public function setUp(): void
	{
		parent::setUp();
		$this->requirePro();
		$this->viewer = User::factory()->create();
		$this->y = Album::factory()->as_root()->owned_by($this->userMayUpload1)->create();
		$this->photo1->albums()->attach($this->y->id);
		AccessPermission::factory()->for_user($this->viewer)->for_album($this->album1)->visible()->create();
		AccessPermission::factory()->for_user($this->viewer)->for_album($this->y)->visible()->create();
		DB::table(PA::PHOTO_ALBUM)->where(PA::PHOTO_ID, '=', $this->photo1->id)->where(PA::ALBUM_ID, '=', $this->album1->id)->update(['cull_status' => 'rejected']);
	}

	public function tearDown(): void
	{
		$this->resetPro();
		parent::tearDown();
	}

	public function testVisitorDoesNotGetTheRejectInItsAlbum(): void
	{
		$this->setAlbum1('hidden_from_visitors');

		self::assertNotContains($this->photo1->id, $this->ratioIds($this->viewer, $this->album1));
		self::assertContains($this->photo1b->id, $this->ratioIds($this->viewer, $this->album1));
		self::assertNotContains($this->photo1->id, $this->v2Ids($this->viewer, $this->album1));
		self::assertSame(1, array_sum($this->bucketCounts($this->viewer, $this->album1)));
	}

	public function testDirectRequestForTheRejectDoesNotReturnIt(): void
	{
		$this->setAlbum1('hidden_from_visitors');

		$response = $this->actingAs($this->viewer)->getJsonV3("Albums/{$this->album1->id}/Photos", ['photo_ids' => [$this->photo1->id]]);
		$this->assertOk($response);
		self::assertSame([], $response->json('ids'));
	}

	public function testVisitorStillSeesThePhotoElsewhere(): void
	{
		$this->setAlbum1('hidden_from_visitors');

		self::assertContains($this->photo1->id, $this->ratioIds($this->viewer, $this->y));
		self::assertContains($this->photo1->id, $this->v2Ids($this->viewer, $this->y));
	}

	public function testCuratorGetsTheRejectInBothModes(): void
	{
		foreach (['hidden_from_visitors', 'hidden_from_everyone'] as $mode) {
			$this->setAlbum1($mode);
			self::assertContains($this->photo1->id, $this->ratioIds($this->userMayUpload1, $this->album1), $mode);
		}
	}

	public function testHiddenFromEveryoneHidesFromVisitorsToo(): void
	{
		$this->setAlbum1('hidden_from_everyone');

		self::assertNotContains($this->photo1->id, $this->ratioIds($this->viewer, $this->album1));
	}

	public function testShownAndDefaultShowEverything(): void
	{
		$this->setAlbum1('shown');
		self::assertContains($this->photo1->id, $this->ratioIds($this->viewer, $this->album1));

		$this->setAlbum1(null);
		self::assertContains($this->photo1->id, $this->ratioIds($this->viewer, $this->album1));
	}

	public function testStoredCountIsTheVisitorCount(): void
	{
		$this->setAlbum1('hidden_from_visitors');
		new RecomputeAlbumStatsJob($this->album1->id, false)->handle();
		self::assertSame(1, (int) DB::table('albums')->where('id', '=', $this->album1->id)->value('num_photos'));

		$this->setAlbum1('shown');
		new RecomputeAlbumStatsJob($this->album1->id, false)->handle();
		self::assertSame(2, (int) DB::table('albums')->where('id', '=', $this->album1->id)->value('num_photos'));
	}

	public function testWithoutProNothingIsHidden(): void
	{
		$this->setAlbum1('hidden_from_visitors');
		$this->resetPro();

		self::assertContains($this->photo1->id, $this->ratioIds($this->viewer, $this->album1));
		new RecomputeAlbumStatsJob($this->album1->id, false)->handle();
		self::assertSame(2, (int) DB::table('albums')->where('id', '=', $this->album1->id)->value('num_photos'));
	}

	private function setAlbum1(?string $mode): void
	{
		DB::table('albums')->where('id', '=', $this->album1->id)->update(['rejected_photos_visibility' => $mode]);
	}

	/**
	 * @return string[]
	 */
	private function ratioIds(User $user, Album $album): array
	{
		$response = $this->actingAs($user)->getJsonV3("Albums/{$album->id}/Photos");
		$this->assertOk($response);

		return $response->json('ids');
	}

	/**
	 * @return string[]
	 */
	private function v2Ids(User $user, Album|string $album): array
	{
		$response = $this->actingAs($user)->getJsonWithData('Album::photos', ['album_id' => is_string($album) ? $album : $album->id]);
		$this->assertOk($response);

		return array_column($response->json('photos'), 'id');
	}

	/**
	 * @return int[]
	 */
	private function bucketCounts(User $user, Album $album): array
	{
		$response = $this->actingAs($user)->getJsonV3("Albums/{$album->id}/Photos/buckets");
		$this->assertOk($response);

		return $response->json('counts');
	}
}
