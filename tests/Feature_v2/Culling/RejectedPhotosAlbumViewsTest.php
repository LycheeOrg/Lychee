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

use App\Actions\Shop\PurchasableService;
use App\Constants\PhotoAlbum as PA;
use App\Enum\CullStatus;
use App\Models\Album;
use App\Models\Configs;
use App\Models\Photo;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\Feature_v2\Base\BaseApiWithDataTest;
use Tests\Traits\RequirePro;

/**
 * Feature 129, FR-129-18, ADR-129-03, S-129-26, T-129-37, T-129-40: album
 * views other than the listing leave out rejects hidden from the viewer by the
 * instance setting (Q-129-22).
 *
 * album4 and its sub-album are public; photo4 sits in album4, subPhoto4 in
 * the sub-album, both with GPS coordinates.
 */
class RejectedPhotosAlbumViewsTest extends BaseApiWithDataTest
{
	use RequirePro;

	protected function setUp(): void
	{
		parent::setUp();
		// FR-129-21: culling is off by default (Q-129-42).
		Configs::set('culling_enabled', true);
		$this->requirePro();
	}

	protected function tearDown(): void
	{
		Configs::set('culling_enabled', false);
		Configs::set('rejected_photos_visibility', 'shown');
		$this->resetPro();
		parent::tearDown();
	}

	public function testAlbumPhotosRelationLeavesTheRejectOutForVisitorsOnly(): void
	{
		$this->rejectAndHide($this->photo4, $this->album4);

		Auth::logout();
		self::assertNotContains($this->photo4->id, $this->idsOf(Album::query()->findOrFail($this->album4->id)->photos()->get()));

		$this->actingAs($this->userLocked);
		self::assertContains($this->photo4->id, $this->idsOf(Album::query()->findOrFail($this->album4->id)->photos()->get()));
	}

	public function testAllPhotosJudgesEachPhotoByItsOwnAlbum(): void
	{
		$this->rejectAndHide($this->subPhoto4, $this->subAlbum4);

		Auth::logout();
		$ids = $this->idsOf(Album::query()->findOrFail($this->album4->id)->all_photos()->get());
		self::assertContains($this->photo4->id, $ids);
		self::assertNotContains($this->subPhoto4->id, $ids);
	}

	public function testEmbedLeavesTheRejectOut(): void
	{
		$this->rejectAndHide($this->photo4, $this->album4);

		$response = $this->getJson('Embed/' . $this->album4->id);
		$this->assertOk($response);
		self::assertNotContains($this->photo4->id, array_column($response->json('photos'), 'id'));
	}

	public function testFrameNeverShowsTheReject(): void
	{
		$this->rejectAndHide($this->photo4, $this->album4);

		$response = $this->getJsonWithData('Photo::random', ['album_id' => $this->album4->id]);
		self::assertNotSame($this->photo4->id, $response->json('id'));
	}

	public function testAlbumMapLeavesTheRejectOut(): void
	{
		// Maps are not public by default, so a logged-in viewer of the public album,
		// who is no editor: `hidden_from_everyone` hides it from them (Q-129-33).
		$this->rejectAndHide($this->photo4, $this->album4, 'hidden_from_everyone');
		Configs::set('map_display', '1');
		try {
			$response = $this->actingAs($this->userNoUpload)->getJsonWithData('Map', ['album_id' => $this->album4->id]);
			$this->assertOk($response);
			self::assertNotContains($this->photo4->id, array_column($response->json('photos'), 'id'));
		} finally {
			Configs::set('map_display', '0');
		}
	}

	public function testRssLeavesOutAPhotoWhoseOnlyAlbumHidesIt(): void
	{
		Configs::set('rss_enable', '1');
		try {
			$this->rejectAndHide($this->photo4, $this->album4);

			$response = $this->get('/feed');
			$this->assertOk($response);
			self::assertStringNotContainsString($this->photo4->id, $response->getContent());
			self::assertStringContainsString($this->subPhoto4->id, $response->getContent());
		} finally {
			Configs::set('rss_enable', '0');
		}
	}

	public function testBasketLeavesTheRejectOut(): void
	{
		$this->rejectAndHide($this->photo4, $this->album4);
		DB::table('purchasables')->insert(['album_id' => $this->album4->id, 'photo_id' => null, 'is_active' => true]);

		Auth::logout();
		$ids = $this->idsOf(resolve(PurchasableService::class)->getPurchasablePhotosInAlbum($this->album4->id));
		self::assertNotContains($this->photo4->id, $ids);
	}

	private function rejectAndHide(Photo $photo, Album $album, string $mode = 'hidden_from_visitors'): void
	{
		DB::table(PA::PHOTO_ALBUM)->where(PA::PHOTO_ID, '=', $photo->id)->where(PA::ALBUM_ID, '=', $album->id)->update(['cull_status' => CullStatus::REJECTED->value]);
		Configs::set('rejected_photos_visibility', $mode);
	}

	/**
	 * @param iterable<Photo> $photos
	 *
	 * @return string[]
	 */
	private function idsOf(iterable $photos): array
	{
		$ids = [];
		foreach ($photos as $photo) {
			$ids[] = $photo->id;
		}

		return $ids;
	}
}
