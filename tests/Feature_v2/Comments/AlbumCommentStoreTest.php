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

use App\Constants\PhotoAlbum as PA;
use App\Http\Requests\Comment\StoreCommentRequest;
use App\Models\Album;
use App\Models\AlbumComment;
use App\Models\Configs;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Feature_v2\Base\BaseApiWithDataTest;
use Tests\Traits\RequirePro;

/**
 * Feature 133, FR-133-05, FR-133-06, FR-133-14, D18, T-133-09:
 * `POST /api/v2/Comment`.
 */
class AlbumCommentStoreTest extends BaseApiWithDataTest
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

	public function testUserWritesAnAlbumComment(): void
	{
		$response = $this->actingAs($this->userMayUpload2)->postJson('Comment', ['album_id' => $this->album1->id, 'content' => 'Lovely light']);
		$this->assertCreated($response);
		$response->assertJsonPath('content', 'Lovely light');
		$response->assertJsonPath('photo_id', null);
		$response->assertJsonPath('is_guest', false);
		$response->assertJsonPath('can_edit', true);

		$comment = AlbumComment::query()->findOrFail($response->json('id'));
		self::assertSame($this->album1->id, $comment->album_id);
		self::assertSame($this->userMayUpload2->id, $comment->user_id);
		self::assertNull($comment->photo_id);
		self::assertNull($comment->guest_name);
	}

	/**
	 * FR-133-06, D6, FR-133-14: from the photo view, or as a reply to a
	 * comment about that photo, the comment carries the photo.
	 */
	public function testUserWritesAboutAPhoto(): void
	{
		$response = $this->actingAs($this->userMayUpload2)->postJson('Comment', ['album_id' => $this->album1->id, 'photo_id' => $this->photo1->id, 'content' => 'Blurry']);
		$this->assertCreated($response);
		$response->assertJsonPath('photo_id', $this->photo1->id);
		self::assertSame($this->photo1->id, AlbumComment::query()->findOrFail($response->json('id'))->photo_id);
	}

	public function testPhotoOfAnotherAlbumIsRefused(): void
	{
		$response = $this->actingAs($this->userMayUpload1)->postJson('Comment', ['album_id' => $this->album1->id, 'photo_id' => $this->photo2->id, 'content' => 'x']);
		$this->assertUnprocessable($response);
		$response->assertJsonValidationErrors(['photo_id']);
	}

	/**
	 * D2: 1 … 2000 characters after trimming; HTML stored as typed.
	 */
	public function testContentLimits(): void
	{
		foreach (['', '   ', str_repeat('é', 2001)] as $content) {
			$response = $this->actingAs($this->userMayUpload1)->postJson('Comment', ['album_id' => $this->album1->id, 'content' => $content]);
			$this->assertUnprocessable($response);
			$response->assertJsonValidationErrors(['content']);
		}

		$this->assertCreated($this->actingAs($this->userMayUpload1)->postJson('Comment', ['album_id' => $this->album1->id, 'content' => str_repeat('é', 2000)]));

		$response = $this->actingAs($this->userMayUpload1)->postJson('Comment', ['album_id' => $this->album1->id, 'content' => "  <b>bold</b>\nline  "]);
		$this->assertCreated($response);
		self::assertSame("<b>bold</b>\nline", AlbumComment::query()->findOrFail($response->json('id'))->content);
	}

	public function testGuestNameIsRefusedFromUsers(): void
	{
		$response = $this->actingAs($this->userMayUpload1)->postJson('Comment', ['album_id' => $this->album1->id, 'content' => 'x', 'guest_name' => 'Eve']);
		$this->assertUnprocessable($response);
		$response->assertJsonValidationErrors(['guest_name']);
	}

	public function testGuestIsRefusedWhileGuestCommentsAreOff(): void
	{
		$this->assertUnauthorized($this->postJson('Comment', ['album_id' => $this->album4->id, 'content' => 'x', 'guest_name' => 'Eve']));
		self::assertSame(0, AlbumComment::query()->count());
	}

	/**
	 * Q-133-09 A: guests give a name.
	 */
	public function testGuestWritesUnderAName(): void
	{
		Configs::set('comments_guest_enabled', true);

		$response = $this->postJson('Comment', ['album_id' => $this->album4->id, 'content' => 'Hello', 'guest_name' => '  Eve  ']);
		$this->assertCreated($response);
		$response->assertJsonPath('author_name', 'Eve');
		$response->assertJsonPath('is_guest', true);
		$response->assertJsonPath('can_edit', false);
		$response->assertJsonPath('can_delete', false);

		$comment = AlbumComment::query()->findOrFail($response->json('id'));
		self::assertNull($comment->user_id);
		self::assertSame('Eve', $comment->guest_name);
	}

	public function testGuestNameIsRequiredAndLimited(): void
	{
		Configs::set('comments_guest_enabled', true);

		foreach ([null, '  ', str_repeat('n', 51)] as $name) {
			$response = $this->postJson('Comment', ['album_id' => $this->album4->id, 'content' => 'x', 'guest_name' => $name]);
			$this->assertUnprocessable($response);
			$response->assertJsonValidationErrors(['guest_name']);
		}
	}

	/**
	 * D18: five guest posts per ten minutes.
	 */
	public function testGuestPostsAreThrottled(): void
	{
		Configs::set('comments_guest_enabled', true);

		for ($i = 0; $i < 5; $i++) {
			$this->assertCreated($this->postJson('Comment', ['album_id' => $this->album4->id, 'content' => 'x' . $i, 'guest_name' => 'Eve']));
		}
		$this->assertStatus($this->postJson('Comment', ['album_id' => $this->album4->id, 'content' => 'x', 'guest_name' => 'Eve']), 429);
	}

	/**
	 * D18: logged-in writers are not throttled.
	 */
	public function testUsersAreNotThrottled(): void
	{
		for ($i = 0; $i < 8; $i++) {
			$this->assertCreated($this->actingAs($this->userMayUpload1)->postJson('Comment', ['album_id' => $this->album1->id, 'content' => 'x' . $i]));
		}
	}

	public function testUserWithoutAccessIsRefused(): void
	{
		$this->assertForbidden($this->actingAs($this->userNoUpload)->postJson('Comment', ['album_id' => $this->album1->id, 'content' => 'x']));
	}

	public function testAlbumSwitchOffIsRefused(): void
	{
		$this->turnOn($this->album1, false);
		$this->assertForbidden($this->actingAs($this->userMayUpload1)->postJson('Comment', ['album_id' => $this->album1->id, 'content' => 'x']));
	}

	public function testWithoutProIsRefused(): void
	{
		$this->resetPro();
		$this->assertSupporterRequired($this->actingAs($this->userMayUpload1)->postJson('Comment', ['album_id' => $this->album1->id, 'content' => 'x']));
	}

	/**
	 * FR-133-04: smart and tag albums take no comments.
	 */
	public function testAlbumsThatTakeNoCommentsAreRefused(): void
	{
		foreach (['recent', $this->tagAlbum1->id] as $album_id) {
			$response = $this->actingAs($this->admin)->postJson('Comment', ['album_id' => $album_id, 'content' => 'x']);
			$this->assertUnprocessable($response);
			$response->assertJsonValidationErrors(['album_id']);
		}
	}

	/**
	 * An id that is not a string is a validation error, not a crash.
	 */
	public function testIdsThatAreNotStringsAreRefused(): void
	{
		foreach (['album_id', 'photo_id'] as $key) {
			$values = ['album_id' => $this->album1->id, 'content' => 'x', $key => [$this->photo1->id]];
			$response = $this->actingAs($this->userMayUpload2)->postJson('Comment', $values);
			$this->assertUnprocessable($response);
			$response->assertJsonValidationErrors([$key]);
		}
	}

	/**
	 * FR-133-06: a photo that leaves the album between the checks and the
	 * write takes no comment along: nothing is stored.
	 */
	public function testPhotoLeavingBeforeTheWriteIsRefused(): void
	{
		$this->app->afterResolving(StoreCommentRequest::class, function (): void {
			DB::table(PA::PHOTO_ALBUM)->where(PA::ALBUM_ID, '=', $this->album1->id)->where(PA::PHOTO_ID, '=', $this->photo1->id)->delete();
		});

		$response = $this->actingAs($this->userMayUpload2)->postJson('Comment', ['album_id' => $this->album1->id, 'photo_id' => $this->photo1->id, 'content' => 'Blurry']);
		$this->assertUnprocessable($response);
		$response->assertJsonValidationErrors(['photo_id']);
		self::assertSame(0, AlbumComment::query()->count());
	}

	/**
	 * Times are stored in UTC, whatever the server's zone, as for photos.
	 */
	public function testTimesAreStoredInUtc(): void
	{
		$zone = date_default_timezone_get();
		try {
			date_default_timezone_set('Europe/Berlin');
			Carbon::setTestNow(Carbon::parse('2026-01-15 13:00:00', 'Europe/Berlin'));

			$response = $this->actingAs($this->userMayUpload2)->postJson('Comment', ['album_id' => $this->album1->id, 'content' => 'x']);
			$this->assertCreated($response);

			$stored = DB::table('album_comments')->where('id', '=', $response->json('id'))->value('created_at');
			self::assertStringStartsWith('2026-01-15 12:00:00', (string) $stored);
		} finally {
			Carbon::setTestNow();
			date_default_timezone_set($zone);
		}
	}

	private function turnOn(Album $album, bool $on = true): void
	{
		DB::table('base_albums')->where('id', '=', $album->id)->update(['is_comments_enabled' => $on]);
	}
}
