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

namespace Tests\Feature_v2\Comments;

use App\Models\Album;
use App\Models\AlbumComment;
use App\Models\Configs;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Tests\Feature_v2\Base\BaseApiWithDataTest;
use Tests\Traits\RequirePro;

/**
 * Feature 133, FR-133-10, NFR-133-03, D12, D13, D20, TE-133-01, T-133-11:
 * `DELETE /api/v2/Comment`.
 */
class AlbumCommentDeleteTest extends BaseApiWithDataTest
{
	use RequirePro;

	private AlbumComment $by_user2;
	private AlbumComment $by_owner;
	private AlbumComment $by_guest;

	public function setUp(): void
	{
		parent::setUp();
		$this->requirePro();
		Configs::set('comments_enabled', true);
		$this->turnOn($this->album1);
		$this->by_user2 = AlbumComment::factory()->in($this->album1)->by($this->userMayUpload2)->create();
		$this->by_owner = AlbumComment::factory()->in($this->album1)->by($this->userMayUpload1)->create();
		$this->by_guest = AlbumComment::factory()->in($this->album1)->byGuest()->create();
	}

	public function tearDown(): void
	{
		Configs::set('comments_enabled', false);
		$this->resetPro();
		parent::tearDown();
	}

	public function testAuthorDeletesTheirOwn(): void
	{
		$this->assertNoContent($this->actingAs($this->userMayUpload2)->deleteJson('Comment', ['comment_ids' => [$this->by_user2->id]]));
		$this->assertGone($this->by_user2);
		$this->assertKept($this->by_owner);
	}

	/**
	 * D23: the author deletes during the 10 minutes after posting, admins at any time.
	 */
	public function testAuthorDeletesOnlyDuringTenMinutes(): void
	{
		$second = AlbumComment::factory()->in($this->album1)->by($this->userMayUpload2)->create();

		$this->travel(9)->minutes();
		$this->assertNoContent($this->actingAs($this->userMayUpload2)->deleteJson('Comment', ['comment_ids' => [$this->by_user2->id]]));
		$this->assertGone($this->by_user2);

		$this->travel(2)->minutes();
		$this->assertForbidden($this->actingAs($this->userMayUpload2)->deleteJson('Comment', ['comment_ids' => [$second->id]]));
		$this->assertKept($second);

		$this->assertNoContent($this->actingAs($this->admin)->deleteJson('Comment', ['comment_ids' => [$second->id]]));
		$this->assertGone($second);
	}

	public function testAdminDeletesAny(): void
	{
		$this->assertNoContent($this->actingAs($this->admin)->deleteJson('Comment', ['comment_ids' => [$this->by_user2->id, $this->by_guest->id]]));
		$this->assertGone($this->by_user2);
		$this->assertGone($this->by_guest);
	}

	/**
	 * N8: the album owner has no extra right.
	 */
	public function testAlbumOwnerCannotDeleteOthers(): void
	{
		$this->assertForbidden($this->actingAs($this->userMayUpload1)->deleteJson('Comment', ['comment_ids' => [$this->by_user2->id]]));
		$this->assertKept($this->by_user2);
	}

	public function testMixedIdsDeleteNothing(): void
	{
		$this->assertForbidden($this->actingAs($this->userMayUpload1)->deleteJson('Comment', ['comment_ids' => [$this->by_owner->id, $this->by_user2->id]]));
		$this->assertKept($this->by_owner);
		$this->assertKept($this->by_user2);
	}

	/**
	 * D12: 1 … 500 distinct known ids.
	 */
	public function testIdListIsValidated(): void
	{
		$cases = [
			[],
			range(1, 501),
			[$this->by_owner->id, $this->by_owner->id],
			[$this->by_owner->id + 1000],
		];
		foreach ($cases as $ids) {
			$response = $this->actingAs($this->admin)->deleteJson('Comment', ['comment_ids' => $ids]);
			$this->assertUnprocessable($response);
		}
		$this->assertKept($this->by_owner);
	}

	/**
	 * NFR-133-03: 500 comments in one call, looked up at once rather than one
	 * query per id.
	 */
	public function testFiveHundredAtOnce(): void
	{
		$rows = [];
		$now = now();
		for ($i = 0; $i < 497; $i++) {
			$rows[] = ['album_id' => $this->album1->id, 'user_id' => $this->userMayUpload2->id, 'content' => 'spam ' . $i, 'created_at' => $now, 'updated_at' => $now];
		}
		DB::table('album_comments')->insert($rows);
		$ids = AlbumComment::query()->pluck('id')->all();
		self::assertCount(500, $ids);

		$queries = $this->commentQueriesOf(fn () => $this->assertNoContent($this->actingAs($this->admin)->deleteJson('Comment', ['comment_ids' => $ids])));
		self::assertSame(0, AlbumComment::query()->count());
		self::assertLessThanOrEqual(3, $queries);
	}

	/**
	 * D12: a list over the limit is refused before any id is looked up.
	 */
	public function testOversizedListIsRefusedUnread(): void
	{
		$queries = $this->commentQueriesOf(fn () => $this->assertUnprocessable($this->actingAs($this->admin)->deleteJson('Comment', ['comment_ids' => range(1, 2000)])));
		self::assertSame(0, $queries);
	}

	/**
	 * @param \Closure(): void $request
	 *
	 * @return int the queries on the comments table while it runs
	 */
	private function commentQueriesOf(\Closure $request): int
	{
		DB::flushQueryLog();
		DB::enableQueryLog();
		$request();
		$count = count(array_filter(DB::getQueryLog(), fn (array $q): bool => str_contains($q['query'], 'album_comments')));
		DB::disableQueryLog();

		return $count;
	}

	/**
	 * D13: guests never delete.
	 */
	public function testGuestCannotDelete(): void
	{
		$this->assertUnauthorized($this->deleteJson('Comment', ['comment_ids' => [$this->by_guest->id]]));
		$this->assertKept($this->by_guest);
	}

	/**
	 * D10, D20: with comments off the author cannot, an admin still can.
	 */
	public function testAlbumSwitchOff(): void
	{
		$this->turnOn($this->album1, false);
		$this->assertForbidden($this->actingAs($this->userMayUpload2)->deleteJson('Comment', ['comment_ids' => [$this->by_user2->id]]));
		$this->assertKept($this->by_user2);

		$this->assertNoContent($this->actingAs($this->admin)->deleteJson('Comment', ['comment_ids' => [$this->by_user2->id]]));
		$this->assertGone($this->by_user2);
	}

	public function testWithoutProIsRefused(): void
	{
		$this->resetPro();
		$this->assertSupporterRequired($this->actingAs($this->admin)->deleteJson('Comment', ['comment_ids' => [$this->by_user2->id]]));
	}

	/**
	 * TE-133-01: an admin deleting other people's comments is logged, without content.
	 */
	public function testAdminDeletionIsLogged(): void
	{
		Log::spy();
		$this->assertNoContent($this->actingAs($this->admin)->deleteJson('Comment', ['comment_ids' => [$this->by_user2->id, $this->by_guest->id]]));

		Log::shouldHaveReceived('info')->withArgs(function (string $message, array $context): bool {
			return str_contains($message, 'comments') &&
				$context['user_id'] === $this->admin->id &&
				$context['count'] === 2 &&
				$context['album_ids'] === [$this->album1->id] &&
				!array_key_exists('content', $context);
		})->once();
	}

	private function assertGone(AlbumComment $comment): void
	{
		self::assertNull(AlbumComment::query()->find($comment->id));
	}

	private function assertKept(AlbumComment $comment): void
	{
		self::assertNotNull(AlbumComment::query()->find($comment->id));
	}

	private function turnOn(Album $album, bool $on = true): void
	{
		DB::table('base_albums')->where('id', '=', $album->id)->update(['is_comments_enabled' => $on]);
	}
}
