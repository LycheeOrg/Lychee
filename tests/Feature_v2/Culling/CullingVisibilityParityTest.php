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
use App\Enum\VisibilityLevel;
use App\Enum\VisibilityReach;
use App\Models\AccessPermission;
use App\Models\Album;
use App\Models\Configs;
use App\Models\User;
use App\Policies\AlbumPolicy;
use App\Policies\AlbumQueryPolicy;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Session;
use Tests\Feature_v2\Base\BaseApiWithDataTest;

/**
 * Feature 129, NFR-129-06, Q-129-32: the SQL side of "the viewer receives
 * this album's culling values" ({@see VisibilityReach} plus
 * {@see AlbumQueryPolicy::appendEditableCondition()} for `EDITABLE`) selects,
 * among the albums the viewer may access, exactly the albums
 * {@see AlbumPolicy::canSeeCulling()} allows, at every level.
 */
class CullingVisibilityParityTest extends BaseApiWithDataTest
{
	public function tearDown(): void
	{
		Configs::set('culling_visibility', 'editor');
		parent::tearDown();
	}

	public function testOwnerWithUpload(): void
	{
		$this->assertParityAtEveryLevel($this->userMayUpload1);
	}

	public function testOwnerWithoutUpload(): void
	{
		$this->assertParityAtEveryLevel($this->userNoUpload);
	}

	public function testUserEditGrant(): void
	{
		$this->assertParityAtEveryLevel($this->userMayUpload2);
	}

	public function testGroupEditGrant(): void
	{
		$this->assertParityAtEveryLevel($this->userWithGroup1);
	}

	public function testCullAndHighlightGrants(): void
	{
		$user = User::factory()->create();
		AccessPermission::factory()->for_user($user)->for_album($this->album2)->visible()->create(['grants_cull' => true]);
		AccessPermission::factory()->for_user($user)->for_album($this->album3)->visible()->create(['grants_highlight' => true]);

		$this->assertParityAtEveryLevel($user);
	}

	public function testGuest(): void
	{
		$this->assertParityAtEveryLevel(null);
	}

	public function testGuestOnLockedAlbumBeforeAndAfterUnlock(): void
	{
		AccessPermission::query()->where('id', '=', $this->perm4->id)->update(['grants_edit' => true, 'password' => Hash::make('secret')]);

		$this->assertParityAtEveryLevel(null);

		Session::put(AlbumPolicy::UNLOCKED_ALBUMS_SESSION_KEY, [$this->album4->id]);
		$this->assertParityAtEveryLevel(null);
	}

	public function testAdmin(): void
	{
		$this->assertParityAtEveryLevel($this->admin);
	}

	private function assertParityAtEveryLevel(?User $user): void
	{
		foreach (VisibilityLevel::cases() as $visibility) {
			Configs::set('culling_visibility', $visibility->value);
			$this->assertParity($user, $visibility);
		}
	}

	private function assertParity(?User $user, VisibilityLevel $visibility): void
	{
		if ($user === null) {
			Auth::logout();
		} else {
			$this->actingAs($user);
		}

		$albums = Album::query()->get();
		$accessible = $albums->filter(fn (Album $a) => Gate::check(AlbumPolicy::CAN_ACCESS, [AbstractAlbum::class, $a]))->pluck('id')->all();

		$sql = match (VisibilityReach::of($user, $visibility)) {
			VisibilityReach::ALL => $accessible,
			VisibilityReach::NONE => [],
			VisibilityReach::EDITABLE => array_values(array_intersect($accessible, $this->editableIds($user))),
		};
		sort($sql);

		$gate = $albums->filter(fn (Album $a) => Gate::check(AlbumPolicy::CAN_SEE_CULLING, [AbstractAlbum::class, $a]))->pluck('id')->sort()->values()->all();

		self::assertSame($gate, array_values($sql), 'SQL culling visibility diverges from AlbumPolicy::canSeeCulling() under ' . $visibility->value);
	}

	/**
	 * @return string[]
	 */
	private function editableIds(?User $user): array
	{
		$query = Album::query()->select('albums.id');
		resolve(AlbumQueryPolicy::class)->appendEditableCondition($query, $user);

		return $query->toBase()->pluck('id')->all();
	}
}
