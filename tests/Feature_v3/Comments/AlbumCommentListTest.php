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

namespace Tests\Feature_v3\Comments;

use App\Models\Album;
use App\Models\AlbumComment;
use App\Models\Configs;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\Feature_v3\Base\BaseApiWithDataTest;
use Tests\Traits\RequirePro;

/**
 * Feature 133, FR-133-07, NFR-133-01, NFR-133-06, T-133-07:
 * `GET /api/v3/Albums/{album_id}/comments`.
 */
class AlbumCommentListTest extends BaseApiWithDataTest
{
	use RequirePro;

	public function setUp(): void
	{
		parent::setUp();
		$this->requirePro();
		Configs::set('comments_enabled', true);
		Configs::set('comments_guest_enabled', false);
		// Q-133-13 A: albums on Default let guests in once guest comments are on.
		Configs::set('comments_guest_default', true);
		$this->turnOn($this->album1);
		$this->turnOn($this->album4);
	}

	public function tearDown(): void
	{
		Configs::set('comments_enabled', false);
		Configs::set('comments_guest_enabled', false);
		Configs::set('comments_guest_default', false);
		$this->resetPro();
		parent::tearDown();
	}

	/**
	 * D5: the 50 newest, oldest first; the cursor loads the older ones.
	 */
	public function testNewestPageOldestFirstThenOlderPage(): void
	{
		$ids = [];
		for ($i = 0; $i < 55; $i++) {
			$ids[] = AlbumComment::factory()->in($this->album1)->by($this->userMayUpload1)->create(['content' => 'c' . $i])->id;
		}

		$response = $this->actingAs($this->userMayUpload1)->getJsonV3($this->uri($this->album1));
		$this->assertOk($response);
		self::assertSame(array_slice($ids, 5), array_column($response->json('comments'), 'id'));
		self::assertSame($ids[5], $response->json('next_cursor'));

		$response = $this->actingAs($this->userMayUpload1)->getJsonV3($this->uri($this->album1), ['cursor' => $ids[5]]);
		$this->assertOk($response);
		self::assertSame(array_slice($ids, 0, 5), array_column($response->json('comments'), 'id'));
		self::assertNull($response->json('next_cursor'));
	}

	public function testShape(): void
	{
		$comment = AlbumComment::factory()->in($this->album1)->about($this->photo1)->by($this->userMayUpload1)->create(['content' => 'Lovely light']);

		$response = $this->actingAs($this->userMayUpload1)->getJsonV3($this->uri($this->album1));
		$this->assertOk($response);
		$response->assertJsonPath('comments.0.id', $comment->id);
		$response->assertJsonPath('comments.0.album_id', $this->album1->id);
		$response->assertJsonPath('comments.0.photo_id', $this->photo1->id);
		$response->assertJsonPath('comments.0.content', 'Lovely light');
		$response->assertJsonPath('comments.0.is_guest', false);
		$response->assertJsonPath('comments.0.edited_at', null);
		self::assertIsString($response->json('comments.0.created_at'));
	}

	/**
	 * R7: the photo view lists only the comments of its photo.
	 */
	public function testPhotoFilter(): void
	{
		$about_photo1 = AlbumComment::factory()->in($this->album1)->about($this->photo1)->by($this->userMayUpload1)->create();
		AlbumComment::factory()->in($this->album1)->about($this->photo1b)->by($this->userMayUpload1)->create();
		AlbumComment::factory()->in($this->album1)->by($this->userMayUpload1)->create();

		$response = $this->actingAs($this->userMayUpload1)->getJsonV3($this->uri($this->album1), ['photo_id' => $this->photo1->id]);
		$this->assertOk($response);
		self::assertSame([$about_photo1->id], array_column($response->json('comments'), 'id'));
	}

	/**
	 * D17: "Only comments without a photo".
	 */
	public function testWithoutPhotoFilter(): void
	{
		$a = AlbumComment::factory()->in($this->album1)->by($this->userMayUpload1)->create();
		AlbumComment::factory()->in($this->album1)->about($this->photo1)->by($this->userMayUpload1)->create();
		$b = AlbumComment::factory()->in($this->album1)->by($this->userMayUpload1)->create();

		$response = $this->actingAs($this->userMayUpload1)->getJsonV3($this->uri($this->album1), ['without_photo' => '1']);
		$this->assertOk($response);
		self::assertSame([$a->id, $b->id], array_column($response->json('comments'), 'id'));
	}

	/**
	 * D17: the filter applies to the album list only, a photo's list stays whole.
	 */
	public function testWithoutPhotoIsIgnoredWithPhoto(): void
	{
		$about_photo1 = AlbumComment::factory()->in($this->album1)->about($this->photo1)->by($this->userMayUpload1)->create();
		AlbumComment::factory()->in($this->album1)->by($this->userMayUpload1)->create();

		$response = $this->actingAs($this->userMayUpload1)->getJsonV3($this->uri($this->album1), ['photo_id' => $this->photo1->id, 'without_photo' => '1']);
		$this->assertOk($response);
		self::assertSame([$about_photo1->id], array_column($response->json('comments'), 'id'));
	}

	public function testPhotoOfAnotherAlbumIsRefused(): void
	{
		$response = $this->actingAs($this->userMayUpload1)->getJsonV3($this->uri($this->album1), ['photo_id' => $this->photo2->id]);
		$this->assertUnprocessable($response);
	}

	/**
	 * FR-133-04: smart albums and tag albums take no comments.
	 */
	public function testAlbumsThatTakeNoCommentsAreRefused(): void
	{
		$this->assertUnprocessable($this->actingAs($this->admin)->getJsonV3('Albums/recent/comments'));
		$this->assertUnprocessable($this->actingAs($this->admin)->getJsonV3('Albums/' . $this->tagAlbum1->id . '/comments'));
	}

	public function testUserWithoutAccessIsRefused(): void
	{
		$this->assertForbidden($this->actingAs($this->userNoUpload)->getJsonV3($this->uri($this->album1)));
	}

	public function testAlbumSwitchOffIsRefused(): void
	{
		$this->turnOn($this->album1, false);
		$this->assertForbidden($this->actingAs($this->userMayUpload1)->getJsonV3($this->uri($this->album1)));
	}

	public function testWithoutProIsRefused(): void
	{
		$this->resetPro();
		$this->assertSupporterRequired($this->actingAs($this->userMayUpload1)->getJsonV3($this->uri($this->album1)));
	}

	/**
	 * Q-133-02 A: guests read only while guest comments are on.
	 */
	public function testGuestReadsOnlyWhenGuestCommentsAreOn(): void
	{
		AlbumComment::factory()->in($this->album4)->by($this->userLocked)->create();

		$this->assertUnauthorized($this->getJsonV3($this->uri($this->album4)));

		Configs::set('comments_guest_enabled', true);
		$response = $this->getJsonV3($this->uri($this->album4));
		$this->assertOk($response);
		self::assertCount(1, $response->json('comments'));
	}

	/**
	 * NFR-133-06: the display name, the username only for logged-in readers,
	 * the typed name for guests.
	 */
	public function testAuthorNames(): void
	{
		Configs::set('comments_guest_enabled', true);
		$no_display = User::factory()->create(['username' => 'plain_user', 'display_name' => null]);
		$with_display = User::factory()->create(['username' => 'named_user', 'display_name' => 'Named User']);
		AlbumComment::factory()->in($this->album4)->by($no_display)->create();
		AlbumComment::factory()->in($this->album4)->by($with_display)->create();
		AlbumComment::factory()->in($this->album4)->byGuest('Eve')->create();

		$response = $this->actingAs($this->userMayUpload1)->getJsonV3($this->uri($this->album4));
		$this->assertOk($response);
		self::assertSame(['plain_user', 'Named User', 'Eve'], array_column($response->json('comments'), 'author_name'));
		self::assertSame([false, false, true], array_column($response->json('comments'), 'is_guest'));

		Auth::logout();
		$response = $this->getJsonV3($this->uri($this->album4));
		$this->assertOk($response);
		self::assertSame([null, 'Named User', 'Eve'], array_column($response->json('comments'), 'author_name'));
	}

	/**
	 * FR-133-10, FR-133-13, D13: authors edit and delete their own, admins
	 * delete any and edit none.
	 */
	public function testEditAndDeleteFlags(): void
	{
		AlbumComment::factory()->in($this->album1)->by($this->userMayUpload2)->create();
		AlbumComment::factory()->in($this->album1)->byGuest()->create();

		$author = $this->actingAs($this->userMayUpload2)->getJsonV3($this->uri($this->album1))->json('comments');
		self::assertSame([true, false], array_column($author, 'can_edit'));
		self::assertSame([true, false], array_column($author, 'can_delete'));

		$owner = $this->actingAs($this->userMayUpload1)->getJsonV3($this->uri($this->album1))->json('comments');
		self::assertSame([false, false], array_column($owner, 'can_edit'));
		self::assertSame([false, false], array_column($owner, 'can_delete'));

		$admin = $this->actingAs($this->admin)->getJsonV3($this->uri($this->album1))->json('comments');
		self::assertSame([false, false], array_column($admin, 'can_edit'));
		self::assertSame([true, true], array_column($admin, 'can_delete'));
	}

	/**
	 * D23, Q-133-15 A: the author's flags end with the 10 minutes after
	 * posting; `changeable_seconds` gives the seconds left on the reader's own
	 * comments only, 0 once they are over.
	 */
	public function testAuthorFlagsEndAfterTenMinutes(): void
	{
		$this->freezeSecond();
		AlbumComment::factory()->in($this->album1)->by($this->userMayUpload2)->create();
		AlbumComment::factory()->in($this->album1)->byGuest()->create();

		$author = $this->actingAs($this->userMayUpload2)->getJsonV3($this->uri($this->album1))->json('comments');
		self::assertSame([600, null], array_column($author, 'changeable_seconds'));
		$admin = $this->actingAs($this->admin)->getJsonV3($this->uri($this->album1))->json('comments');
		self::assertSame([null, null], array_column($admin, 'changeable_seconds'));

		$this->travel(3)->minutes();
		$author = $this->actingAs($this->userMayUpload2)->getJsonV3($this->uri($this->album1))->json('comments');
		self::assertSame([420, null], array_column($author, 'changeable_seconds'));

		$this->travel(8)->minutes();
		$author = $this->actingAs($this->userMayUpload2)->getJsonV3($this->uri($this->album1))->json('comments');
		self::assertSame([0, null], array_column($author, 'changeable_seconds'));
		self::assertSame([false, false], array_column($author, 'can_edit'));
		self::assertSame([false, false], array_column($author, 'can_delete'));
		$admin = $this->actingAs($this->admin)->getJsonV3($this->uri($this->album1))->json('comments');
		self::assertSame([true, true], array_column($admin, 'can_delete'));
	}

	/**
	 * D22: `is_own` marks the logged-in reader's own comments, never a guest's.
	 */
	public function testOwnFlag(): void
	{
		Configs::set('comments_guest_enabled', true);
		AlbumComment::factory()->in($this->album4)->by($this->userMayUpload2)->create();
		AlbumComment::factory()->in($this->album4)->byGuest()->create();

		$author = $this->actingAs($this->userMayUpload2)->getJsonV3($this->uri($this->album4))->json('comments');
		self::assertSame([true, false], array_column($author, 'is_own'));

		$admin = $this->actingAs($this->admin)->getJsonV3($this->uri($this->album4))->json('comments');
		self::assertSame([false, false], array_column($admin, 'is_own'));

		Auth::logout();
		$guest = $this->getJsonV3($this->uri($this->album4))->json('comments');
		self::assertSame([false, false], array_column($guest, 'is_own'));
	}

	/**
	 * NFR-133-01: the query count does not grow with the comments.
	 */
	public function testQueryCountDoesNotGrowWithComments(): void
	{
		$this->createByManyUsers(3);
		// The first request loads the settings, cached afterwards.
		$this->countQueries();
		$few = $this->countQueries();

		$this->createByManyUsers(30);
		$many = $this->countQueries();

		self::assertSame($few, $many);
	}

	private function createByManyUsers(int $count): void
	{
		for ($i = 0; $i < $count; $i++) {
			AlbumComment::factory()->in($this->album1)->about($this->photo1)->by(User::factory()->create())->create();
		}
	}

	private function countQueries(): int
	{
		$this->actingAs($this->userMayUpload1);
		DB::flushQueryLog();
		DB::enableQueryLog();
		$this->assertOk($this->getJsonV3($this->uri($this->album1)));
		$count = count(DB::getQueryLog());
		DB::disableQueryLog();

		return $count;
	}

	private function uri(Album $album): string
	{
		return 'Albums/' . $album->id . '/comments';
	}

	private function turnOn(Album $album, bool $on = true): void
	{
		DB::table('base_albums')->where('id', '=', $album->id)->update(['is_comments_enabled' => $on]);
	}
}
