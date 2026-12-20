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

use App\Contracts\Models\AbstractAlbum;
use App\Models\Album;
use App\Models\Configs;
use App\Models\TagAlbum;
use App\Models\User;
use App\Policies\AlbumPolicy;
use App\SmartAlbums\RecentAlbum;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Tests\Feature_v2\Base\BaseApiWithDataTest;
use Tests\Traits\RequirePro;

/**
 * Feature 133, FR-133-01, FR-133-04, FR-133-11, ADR-133-01, T-133-03,
 * T-133-42: who reads and writes comments in an album.
 */
class CommentRightsTest extends BaseApiWithDataTest
{
	use RequirePro;

	public function setUp(): void
	{
		parent::setUp();
		$this->requirePro();
		Configs::set('comments_enabled', true);
		Configs::set('comments_guest_enabled', false);
		$this->turnOn($this->album1);
		$this->turnOn($this->album4);
	}

	public function tearDown(): void
	{
		Configs::set('comments_enabled', false);
		Configs::set('comments_default', false);
		Configs::set('comments_guest_enabled', false);
		Configs::set('comments_guest_default', false);
		$this->resetPro();
		parent::tearDown();
	}

	public function testOwnerReadsAndWrites(): void
	{
		$this->assertRights($this->userMayUpload1, $this->album1, true);
	}

	public function testSharedUserReadsAndWrites(): void
	{
		$this->assertRights($this->userMayUpload2, $this->album1, true);
	}

	public function testGroupMemberReadsAndWrites(): void
	{
		$this->assertRights($this->userWithGroup1, $this->album1, true);
	}

	/**
	 * ADR-133-01: no share permission, any logged-in user who can open the album.
	 */
	public function testLoggedInUserOfPublicAlbumReadsAndWrites(): void
	{
		$this->assertRights($this->userMayUpload1, $this->album4, true);
	}

	public function testUserWithoutAccessHasNothing(): void
	{
		$this->assertRights($this->userNoUpload, $this->album1, false);
	}

	public function testAdminReadsAndWrites(): void
	{
		$this->assertRights($this->admin, $this->album1, true);
	}

	public function testGuestHasNothingWhileGuestCommentsAreOff(): void
	{
		$this->assertRights(null, $this->album4, false);
	}

	/**
	 * Q-133-13 A, S-133-38: an album left on Default for guests follows `comments_guest_default`.
	 */
	public function testGuestOnDefaultFollowsTheGuestDefault(): void
	{
		Configs::set('comments_guest_enabled', true);
		$this->assertRights(null, $this->album4, false);

		Configs::set('comments_guest_default', true);
		$this->assertRights(null, $this->album4, true);
	}

	/**
	 * Q-133-13 A, S-133-38: the album's guest On and Off win over the guest default.
	 */
	public function testGuestOnAndOffOverrideTheGuestDefault(): void
	{
		Configs::set('comments_guest_enabled', true);
		$this->letGuests($this->album4, true);
		$this->assertRights(null, $this->album4, true);

		Configs::set('comments_guest_default', true);
		$this->letGuests($this->album4, false);
		$this->assertRights(null, $this->album4, false);
	}

	/**
	 * Q-133-13 A, S-133-38: `comments_guest_enabled` off keeps guests out, whatever the album says.
	 */
	public function testGuestSwitchOffKeepsGuestsOutOfAlbumsSetToOn(): void
	{
		Configs::set('comments_guest_default', true);
		$this->letGuests($this->album4, true);
		$this->assertRights(null, $this->album4, false);
	}

	/**
	 * Q-133-13 A, S-133-38: the guest choice concerns guests only.
	 */
	public function testLoggedInUsersIgnoreTheGuestChoice(): void
	{
		Configs::set('comments_guest_enabled', true);
		$this->letGuests($this->album4, false);
		$this->assertRights($this->userMayUpload1, $this->album4, true);
	}

	/**
	 * Q-133-13 A: the album comments Off stops guests even when it lets them in.
	 */
	public function testAlbumSwitchOffStopsGuestsTheAlbumLetsIn(): void
	{
		Configs::set('comments_guest_enabled', true);
		$this->letGuests($this->album4, true);
		$this->turnOn($this->album4, false);
		$this->assertRights(null, $this->album4, false);
	}

	public function testGuestWithoutAccessHasNothingEvenWhenGuestCommentsAreOn(): void
	{
		Configs::set('comments_guest_enabled', true);
		Configs::set('comments_guest_default', true);
		$this->assertRights(null, $this->album1, false);
	}

	/**
	 * D10: the album switch off stops everyone, admins included.
	 */
	public function testAlbumSwitchOffStopsEveryone(): void
	{
		$this->turnOn($this->album1, false);
		$this->assertRights($this->userMayUpload1, $this->album1, false);
		$this->assertRights($this->admin, $this->album1, false);
	}

	/**
	 * D10: the instance switch off stops everyone, admins included.
	 */
	public function testInstanceSwitchOffStopsEveryone(): void
	{
		Configs::set('comments_enabled', false);
		$this->assertRights($this->userMayUpload1, $this->album1, false);
		$this->assertRights($this->admin, $this->album1, false);
	}

	/**
	 * Q-133-12 B, S-133-34: an album left on Default follows `comments_default`.
	 */
	public function testDefaultFollowsTheInstanceDefault(): void
	{
		$this->turnOn($this->album1, null);
		$this->assertRights($this->userMayUpload1, $this->album1, false);

		Configs::set('comments_default', true);
		$this->assertRights($this->userMayUpload1, $this->album1, true);
	}

	/**
	 * Q-133-12 B, S-133-34: On and Off win over the default.
	 */
	public function testOnAndOffOverrideTheDefault(): void
	{
		Configs::set('comments_default', false);
		$this->assertRights($this->userMayUpload1, $this->album1, true);

		Configs::set('comments_default', true);
		$this->turnOn($this->album1, false);
		$this->assertRights($this->userMayUpload1, $this->album1, false);
	}

	/**
	 * Q-133-12 B, D10: the instance switch off stops albums on Default too.
	 */
	public function testInstanceSwitchOffStopsDefaultAlbums(): void
	{
		Configs::set('comments_default', true);
		Configs::set('comments_enabled', false);
		$this->turnOn($this->album1, null);
		$this->assertRights($this->userMayUpload1, $this->album1, false);
	}

	/**
	 * FR-133-01, D1: Pro only, admins included.
	 */
	public function testWithoutProNobody(): void
	{
		$this->resetPro();
		$this->assertRights($this->userMayUpload1, $this->album1, false);
		$this->assertRights($this->admin, $this->album1, false);
	}

	/**
	 * FR-133-04: tag albums never take comments, even with their switch set.
	 */
	public function testTagAlbumTakesNoComments(): void
	{
		DB::table('base_albums')->where('id', '=', $this->tagAlbum1->id)->update(['is_comments_enabled' => true]);
		$tag_album = TagAlbum::query()->findOrFail($this->tagAlbum1->id);

		$this->actingAs($this->admin);
		self::assertFalse(Gate::check(AlbumPolicy::CAN_READ_COMMENTS, [AbstractAlbum::class, $tag_album]));
		self::assertFalse(Gate::check(AlbumPolicy::CAN_COMMENT, [AbstractAlbum::class, $tag_album]));
	}

	/**
	 * FR-133-04, R5: smart albums and the root take no comments.
	 */
	public function testSmartAlbumAndRootTakeNoComments(): void
	{
		$this->actingAs($this->admin);
		$recent = RecentAlbum::getInstance();
		self::assertFalse(Gate::check(AlbumPolicy::CAN_READ_COMMENTS, [AbstractAlbum::class, $recent]));
		self::assertFalse(Gate::check(AlbumPolicy::CAN_COMMENT, [AbstractAlbum::class, $recent]));
		self::assertFalse(Gate::check(AlbumPolicy::CAN_READ_COMMENTS, [AbstractAlbum::class, null]));
		self::assertFalse(Gate::check(AlbumPolicy::CAN_COMMENT, [AbstractAlbum::class, null]));
	}

	/**
	 * FR-133-11: the album rights v8 receives carry both flags.
	 */
	public function testAlbumHeadCarriesTheRights(): void
	{
		$response = $this->actingAs($this->userMayUpload2)->getJsonWithData('Album::head', ['album_id' => $this->album1->id]);
		$this->assertOk($response);
		self::assertTrue($response->json('resource.rights.can_read_comments'));
		self::assertTrue($response->json('resource.rights.can_comment'));

		$this->turnOn($this->album1, false);
		$response = $this->actingAs($this->userMayUpload2)->getJsonWithData('Album::head', ['album_id' => $this->album1->id]);
		$this->assertOk($response);
		self::assertFalse($response->json('resource.rights.can_read_comments'));
		self::assertFalse($response->json('resource.rights.can_comment'));
	}

	/**
	 * FR-133-03: v8 shows the album toggle only on Pro with the instance switch on.
	 */
	public function testInitConfigTellsWhetherCommentsAreOn(): void
	{
		$response = $this->actingAs($this->userMayUpload1)->getJson('Gallery::Init');
		$this->assertOk($response);
		self::assertTrue($response->json('is_comments_enabled'));

		Configs::set('comments_enabled', false);
		$response = $this->actingAs($this->userMayUpload1)->getJson('Gallery::Init');
		$this->assertOk($response);
		self::assertFalse($response->json('is_comments_enabled'));
	}

	/**
	 * Q-133-13 A: v8 shows the album's guest choice only while guests may comment on the instance.
	 */
	public function testInitConfigTellsWhetherGuestCommentsAreOn(): void
	{
		$response = $this->actingAs($this->userMayUpload1)->getJson('Gallery::Init');
		$this->assertOk($response);
		self::assertFalse($response->json('is_guest_comments_enabled'));

		Configs::set('comments_guest_enabled', true);
		$response = $this->actingAs($this->userMayUpload1)->getJson('Gallery::Init');
		$this->assertOk($response);
		self::assertTrue($response->json('is_guest_comments_enabled'));

		Configs::set('comments_enabled', false);
		$response = $this->actingAs($this->userMayUpload1)->getJson('Gallery::Init');
		$this->assertOk($response);
		self::assertFalse($response->json('is_guest_comments_enabled'));
	}

	private function letGuests(Album $album, ?bool $on): void
	{
		DB::table('base_albums')->where('id', '=', $album->id)->update(['is_guest_comments_enabled' => $on]);
	}

	private function turnOn(Album $album, ?bool $on = true): void
	{
		DB::table('base_albums')->where('id', '=', $album->id)->update(['is_comments_enabled' => $on]);
	}

	private function assertRights(?User $user, Album $album, bool $expected): void
	{
		if ($user === null) {
			Auth::logout();
		} else {
			$this->actingAs($user);
		}
		$fresh = Album::query()->findOrFail($album->id);

		self::assertSame($expected, Gate::check(AlbumPolicy::CAN_READ_COMMENTS, [AbstractAlbum::class, $fresh]), 'read');
		self::assertSame($expected, Gate::check(AlbumPolicy::CAN_COMMENT, [AbstractAlbum::class, $fresh]), 'write');
	}
}
