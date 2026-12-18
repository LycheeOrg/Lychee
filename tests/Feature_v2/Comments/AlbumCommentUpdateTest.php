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
use Tests\Feature_v2\Base\BaseApiWithDataTest;
use Tests\Traits\RequirePro;

/**
 * Feature 133, FR-133-13, D13, D14, T-133-11: `PATCH /api/v2/Comment`.
 */
class AlbumCommentUpdateTest extends BaseApiWithDataTest
{
	use RequirePro;

	private AlbumComment $comment;

	public function setUp(): void
	{
		parent::setUp();
		// Q-133-13 A: albums on Default let guests in once guest comments are on.
		Configs::set('comments_guest_default', true);
		$this->requirePro();
		Configs::set('comments_enabled', true);
		$this->turnOn($this->album1);
		$this->comment = AlbumComment::factory()->in($this->album1)->about($this->photo1)->by($this->userMayUpload2)->create(['content' => 'Bluury']);
	}

	public function tearDown(): void
	{
		Configs::set('comments_enabled', false);
		Configs::set('comments_guest_enabled', false);
		Configs::set('comments_guest_default', false);
		$this->resetPro();
		parent::tearDown();
	}

	public function testAuthorEditsTheContent(): void
	{
		$response = $this->actingAs($this->userMayUpload2)->patchJson('Comment', ['comment_id' => $this->comment->id, 'content' => '  Blurry  ']);
		$this->assertOk($response);
		$response->assertJsonPath('content', 'Blurry');
		self::assertNotNull($response->json('edited_at'));

		$fresh = $this->comment->fresh();
		self::assertSame('Blurry', $fresh->content);
		self::assertNotNull($fresh->edited_at);
		// D14: the reference never changes.
		self::assertSame($this->photo1->id, $fresh->photo_id);
	}

	/**
	 * D23: the author edits during the 10 minutes after posting; an edit does not restart them.
	 */
	public function testAuthorEditsOnlyDuringTenMinutes(): void
	{
		$this->travel(9)->minutes();
		$this->assertOk($this->actingAs($this->userMayUpload2)->patchJson('Comment', ['comment_id' => $this->comment->id, 'content' => 'Blurry']));

		$this->travel(2)->minutes();
		$this->assertForbidden($this->actingAs($this->userMayUpload2)->patchJson('Comment', ['comment_id' => $this->comment->id, 'content' => 'Sharp']));
		self::assertSame('Blurry', $this->comment->fresh()->content);
	}

	/**
	 * N8: nobody else edits, admins and album owners included.
	 */
	public function testOthersCannotEdit(): void
	{
		foreach ([$this->admin, $this->userMayUpload1, $this->userWithGroup1] as $user) {
			$this->assertForbidden($this->actingAs($user)->patchJson('Comment', ['comment_id' => $this->comment->id, 'content' => 'x']));
		}
		self::assertSame('Bluury', $this->comment->fresh()->content);
	}

	/**
	 * D13: guests never edit.
	 */
	public function testGuestCannotEditAGuestComment(): void
	{
		Configs::set('comments_guest_enabled', true);
		$this->turnOn($this->album4);
		$guest_comment = AlbumComment::factory()->in($this->album4)->byGuest('Eve')->create();

		$this->assertUnauthorized($this->patchJson('Comment', ['comment_id' => $guest_comment->id, 'content' => 'x']));
	}

	public function testContentIsValidated(): void
	{
		foreach (['', str_repeat('a', 2001)] as $content) {
			$response = $this->actingAs($this->userMayUpload2)->patchJson('Comment', ['comment_id' => $this->comment->id, 'content' => $content]);
			$this->assertUnprocessable($response);
			$response->assertJsonValidationErrors(['content']);
		}
	}

	public function testUnknownCommentIsNotFound(): void
	{
		$this->assertNotFound($this->actingAs($this->userMayUpload2)->patchJson('Comment', ['comment_id' => $this->comment->id + 1000, 'content' => 'x']));
	}

	public function testAlbumSwitchOffStopsTheAuthor(): void
	{
		$this->turnOn($this->album1, false);
		$this->assertForbidden($this->actingAs($this->userMayUpload2)->patchJson('Comment', ['comment_id' => $this->comment->id, 'content' => 'x']));
	}

	public function testWithoutProIsRefused(): void
	{
		$this->resetPro();
		$this->assertSupporterRequired($this->actingAs($this->userMayUpload2)->patchJson('Comment', ['comment_id' => $this->comment->id, 'content' => 'x']));
	}

	private function turnOn(Album $album, bool $on = true): void
	{
		DB::table('base_albums')->where('id', '=', $album->id)->update(['is_comments_enabled' => $on]);
	}
}
