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

use App\Models\AlbumComment;
use App\Models\Configs;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\Feature_v3\Base\BaseApiWithDataTest;
use Tests\Traits\RequirePro;

/**
 * Feature 133, FR-133-12, D20, T-133-13: `GET /api/v3/Comments`, the admin
 * listing behind the Moderation page's "Comments" tab.
 */
class CommentModerationListTest extends BaseApiWithDataTest
{
	use RequirePro;

	public function setUp(): void
	{
		parent::setUp();
		$this->requirePro();
	}

	public function tearDown(): void
	{
		Configs::set('comments_enabled', false);
		$this->resetPro();
		parent::tearDown();
	}

	public function testAdminListsNewestFirstWithTheAlbumTitle(): void
	{
		$older = AlbumComment::factory()->in($this->album1)->by($this->userMayUpload2)->create();
		$newer = AlbumComment::factory()->in($this->album2)->about($this->photo2)->byGuest('Eve')->create();

		$response = $this->actingAs($this->admin)->getJsonV3('Comments');
		$this->assertOk($response);
		self::assertSame([$newer->id, $older->id], array_column(array_column($response->json('items'), 'comment'), 'id'));
		$response->assertJsonPath('items.0.album_title', $this->album2->title);
		$response->assertJsonPath('items.0.comment.author_name', 'Eve');
		$response->assertJsonPath('items.0.comment.photo_id', $this->photo2->id);
		$response->assertJsonPath('items.0.comment.can_delete', true);
		$response->assertJsonPath('items.1.album_title', $this->album1->title);
		$response->assertJsonPath('total', 2);
	}

	public function testHundredPerPage(): void
	{
		$now = now();
		$rows = [];
		for ($i = 0; $i < 105; $i++) {
			$rows[] = ['album_id' => $this->album1->id, 'user_id' => $this->userMayUpload1->id, 'content' => 'c' . $i, 'created_at' => $now, 'updated_at' => $now];
		}
		DB::table('album_comments')->insert($rows);

		$first = $this->actingAs($this->admin)->getJsonV3('Comments');
		$this->assertOk($first);
		self::assertCount(100, $first->json('items'));
		$first->assertJsonPath('current_page', 1);
		$first->assertJsonPath('last_page', 2);

		$second = $this->actingAs($this->admin)->getJsonV3('Comments', ['page' => 2]);
		$this->assertOk($second);
		self::assertCount(5, $second->json('items'));
	}

	public function testAlbumFilter(): void
	{
		AlbumComment::factory()->in($this->album1)->by($this->userMayUpload2)->create();
		$in_album2 = AlbumComment::factory()->in($this->album2)->by($this->userMayUpload2)->create();

		$response = $this->actingAs($this->admin)->getJsonV3('Comments', ['album_id' => $this->album2->id]);
		$this->assertOk($response);
		self::assertSame([$in_album2->id], array_column(array_column($response->json('items'), 'comment'), 'id'));
	}

	/**
	 * D20: every stored comment, whatever the switches.
	 */
	public function testListsCommentsWhateverTheSwitches(): void
	{
		Configs::set('comments_enabled', false);
		AlbumComment::factory()->in($this->album1)->by($this->userMayUpload2)->create();

		$response = $this->actingAs($this->admin)->getJsonV3('Comments');
		$this->assertOk($response);
		self::assertCount(1, $response->json('items'));
	}

	/**
	 * D20, D23: an admin edits their own comment during the 10 minutes only
	 * where the album takes comments, as PATCH checks; they delete it anywhere.
	 */
	public function testOwnCommentIsEditableOnlyWhereTheAlbumTakesComments(): void
	{
		Configs::set('comments_enabled', true);
		DB::table('base_albums')->where('id', '=', $this->album1->id)->update(['is_comments_enabled' => true]);
		DB::table('base_albums')->where('id', '=', $this->album2->id)->update(['is_comments_enabled' => false]);
		$open = AlbumComment::factory()->in($this->album1)->by($this->admin)->create();
		$closed = AlbumComment::factory()->in($this->album2)->by($this->admin)->create();

		$response = $this->actingAs($this->admin)->getJsonV3('Comments');
		$this->assertOk($response);
		$comments = array_column(array_column($response->json('items'), 'comment'), null, 'id');
		self::assertTrue($comments[$open->id]['can_edit']);
		self::assertTrue($comments[$open->id]['can_delete']);
		self::assertFalse($comments[$closed->id]['can_edit']);
		self::assertTrue($comments[$closed->id]['can_delete']);
	}

	public function testOnlyAdmins(): void
	{
		$this->assertForbidden($this->actingAs($this->userMayUpload1)->getJsonV3('Comments'));
		Auth::logout();
		$this->assertUnauthorized($this->getJsonV3('Comments'));
	}

	public function testWithoutProIsRefused(): void
	{
		$this->resetPro();
		$this->assertSupporterRequired($this->actingAs($this->admin)->getJsonV3('Comments'));
	}
}
