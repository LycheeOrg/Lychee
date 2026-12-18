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

use App\Contracts\Models\AbstractAlbum;
use App\Models\AccessPermission;
use App\Models\Album;
use App\Models\Configs;
use App\Models\User;
use App\Policies\AlbumPolicy;
use App\SmartAlbums\RecentAlbum;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Tests\Feature_v2\Base\BaseApiWithDataTest;
use Tests\Traits\RequirePro;

/**
 * Feature 129, FR-129-07, FR-129-08, S-129-06, S-129-32, T-129-07: highlight
 * and cull rights per album, and who reads culling values (the
 * `culling_visibility` setting, default `editor`, Q-129-32).
 */
class CullingRightsTest extends BaseApiWithDataTest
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
		Configs::set('culling_visibility', 'editor');
		$this->resetPro();
		parent::tearDown();
	}

	public function testOwnerWithEditRightMayDoEverything(): void
	{
		$this->assertRights($this->userMayUpload1, $this->album1, highlight: true, cull: true, see: true);
	}

	/**
	 * Q-129-32 B: `editor` is `CAN_EDIT`, which an owner without `may_edit` lacks.
	 */
	public function testOwnerWithoutEditRightNeedsAGrantAndDoesNotRead(): void
	{
		$this->assertRights($this->userNoUpload, $this->album3, highlight: false, cull: false, see: false);
	}

	public function testAdminMayDoEverything(): void
	{
		$this->assertRights($this->admin, $this->album1, highlight: true, cull: true, see: true);
	}

	public function testEditGrantImpliesBoth(): void
	{
		$this->assertRights($this->userMayUpload2, $this->album1, highlight: true, cull: true, see: true);
	}

	public function testGroupEditGrantImpliesBoth(): void
	{
		$this->assertRights($this->userWithGroup1, $this->album1, highlight: true, cull: true, see: true);
	}

	public function testHighlightGrantOnly(): void
	{
		$user = User::factory()->create();
		AccessPermission::factory()->for_user($user)->for_album($this->album2)->visible()->create(['grants_highlight' => true]);

		$this->assertRights($user, $this->album2, highlight: true, cull: false, see: false);
	}

	public function testCullGrantOnly(): void
	{
		$user = User::factory()->create();
		AccessPermission::factory()->for_user($user)->for_album($this->album2)->visible()->create(['grants_cull' => true]);

		// Q-129-32 B: the cull right does not show the values.
		$this->assertRights($user, $this->album2, highlight: false, cull: true, see: false);
	}

	/**
	 * Q-129-28: without Pro nobody may cull, but whoever the setting names
	 * still sees the values.
	 */
	public function testWithoutProEditorsStillSee(): void
	{
		$this->resetPro();

		$this->assertRights($this->userMayUpload2, $this->album1, highlight: true, cull: false, see: true);
		$this->assertRights($this->userMayUpload1, $this->album1, highlight: true, cull: false, see: true);
	}

	/**
	 * Q-129-32 B: `authenticated` shows the values to every logged-in user
	 * who may access the album, guests not.
	 */
	public function testAuthenticatedLevel(): void
	{
		Configs::set('culling_visibility', 'authenticated');
		$user = User::factory()->create();
		AccessPermission::factory()->for_user($user)->for_album($this->album2)->visible()->create();

		$this->assertRights($user, $this->album2, highlight: false, cull: false, see: true);
		$this->assertRights($this->userNoUpload, $this->album4, highlight: false, cull: false, see: true);
		$this->assertRights(null, $this->album4, highlight: false, cull: false, see: false);
		$this->assertRights($user, $this->album1, highlight: false, cull: false, see: false);
	}

	/**
	 * Q-129-32 B: `anonymous` shows them to guests of a public album too.
	 */
	public function testAnonymousLevel(): void
	{
		Configs::set('culling_visibility', 'anonymous');

		$this->assertRights(null, $this->album4, highlight: false, cull: false, see: true);
		$this->assertRights(null, $this->album1, highlight: false, cull: false, see: false);
	}

	public function testNoGrantGivesNothing(): void
	{
		$this->assertRights($this->userNoUpload, $this->album1, highlight: false, cull: false, see: false);
	}

	public function testPublicHighlightGrantLetsAGuestHighlight(): void
	{
		AccessPermission::query()->where('id', '=', $this->perm4->id)->update(['grants_highlight' => true]);

		$this->assertRights(null, $this->album4, highlight: true, cull: false, see: false);
	}

	public function testPublicGrantsOnALockedAlbumNeedUnlocking(): void
	{
		AccessPermission::query()->where('id', '=', $this->perm4->id)->update([
			'grants_highlight' => true,
			'grants_cull' => true,
			'password' => Hash::make('secret'),
		]);

		$this->assertRights(null, $this->album4, highlight: false, cull: false, see: false);
	}

	public function testPublicCullGrantLetsAGuestCull(): void
	{
		AccessPermission::query()->where('id', '=', $this->perm4->id)->update(['grants_cull' => true]);

		// Q-129-32 B: under `editor` the guest culls without seeing the values.
		$this->assertRights(null, $this->album4, highlight: false, cull: true, see: false);
	}

	public function testNothingOutsideARegularAlbum(): void
	{
		$this->actingAs($this->admin);
		foreach ([$this->tagAlbum1, RecentAlbum::getInstance()] as $album) {
			self::assertFalse(Gate::check(AlbumPolicy::CAN_HIGHLIGHT, [AbstractAlbum::class, $album]));
			self::assertFalse(Gate::check(AlbumPolicy::CAN_CULL, [AbstractAlbum::class, $album]));
			self::assertFalse(Gate::check(AlbumPolicy::CAN_SEE_CULLING, [AbstractAlbum::class, $album]));
		}
	}

	public function testAlbumHeadCarriesTheRights(): void
	{
		$response = $this->actingAs($this->userMayUpload1)->getJsonWithData('Album::head', ['album_id' => $this->album1->id]);
		$this->assertOk($response);
		$response->assertJsonPath('resource.rights.can_highlight', true);
		$response->assertJsonPath('resource.rights.can_cull', true);

		$response = $this->actingAs($this->userMayUpload2)->getJsonWithData('Album::head', ['album_id' => $this->album2->id]);
		$this->assertOk($response);

		Auth::logout();
		$response = $this->getJsonWithData('Album::head', ['album_id' => $this->album4->id]);
		$this->assertOk($response);
		$response->assertJsonPath('resource.rights.can_highlight', false);
		$response->assertJsonPath('resource.rights.can_cull', false);
	}

	private function assertRights(?User $user, Album $album, bool $highlight, bool $cull, bool $see): void
	{
		if ($user === null) {
			Auth::logout();
		} else {
			$this->actingAs($user);
		}
		$fresh = Album::query()->findOrFail($album->id);

		self::assertSame($highlight, Gate::check(AlbumPolicy::CAN_HIGHLIGHT, [AbstractAlbum::class, $fresh]), 'highlight');
		self::assertSame($cull, Gate::check(AlbumPolicy::CAN_CULL, [AbstractAlbum::class, $fresh]), 'cull');
		self::assertSame($see, Gate::check(AlbumPolicy::CAN_SEE_CULLING, [AbstractAlbum::class, $fresh]), 'see culling');
	}
}
