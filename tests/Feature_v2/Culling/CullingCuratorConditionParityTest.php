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
use App\Models\User;
use App\Policies\AlbumPolicy;
use App\Policies\AlbumQueryPolicy;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Session;
use Tests\Feature_v2\Base\BaseApiWithDataTest;
use Tests\Traits\RequirePro;

/**
 * Feature 129, NFR-129-06, T-129-08: {@see AlbumQueryPolicy::appendCullingCuratorCondition()}
 * selects exactly the albums {@see AlbumPolicy::canSeeCulling()} allows.
 */
class CullingCuratorConditionParityTest extends BaseApiWithDataTest
{
	use RequirePro;

	public function setUp(): void
	{
		parent::setUp();
		$this->requirePro();
	}

	public function tearDown(): void
	{
		$this->resetPro();
		parent::tearDown();
	}

	public function testOwnerWithUpload(): void
	{
		$this->assertParity($this->userMayUpload1, expect_some: true);
	}

	public function testOwnerWithoutUpload(): void
	{
		$this->assertParity($this->userNoUpload, expect_some: true);
	}

	public function testUserEditGrant(): void
	{
		$this->assertParity($this->userMayUpload2, expect_some: true);
	}

	public function testGroupEditGrant(): void
	{
		$this->assertParity($this->userWithGroup1, expect_some: true);
	}

	public function testCullAndHighlightGrants(): void
	{
		$user = User::factory()->create();
		AccessPermission::factory()->for_user($user)->for_album($this->album2)->visible()->create(['grants_cull' => true]);
		AccessPermission::factory()->for_user($user)->for_album($this->album3)->visible()->create(['grants_highlight' => true]);

		$this->assertParity($user, expect_some: true);
	}

	public function testGuestWithPublicCullGrant(): void
	{
		AccessPermission::query()->where('id', '=', $this->perm4->id)->update(['grants_cull' => true]);

		$this->assertParity(null, expect_some: true);
	}

	public function testGuestOnLockedAlbumBeforeAndAfterUnlock(): void
	{
		AccessPermission::query()->where('id', '=', $this->perm4->id)->update(['grants_cull' => true, 'password' => Hash::make('secret')]);

		$this->assertParity(null, expect_some: false);

		Session::put(AlbumPolicy::UNLOCKED_ALBUMS_SESSION_KEY, [$this->album4->id]);
		$this->assertParity(null, expect_some: true);
	}

	public function testAdmin(): void
	{
		$this->assertParity($this->admin, expect_some: true);
	}

	/**
	 * Q-129-28: neither side checks the edition.
	 */
	public function testNonProSelectsTheSame(): void
	{
		$this->resetPro();

		$this->assertParity($this->admin, expect_some: true);
		$this->assertParity($this->userMayUpload1, expect_some: true);
	}

	private function assertParity(?User $user, bool $expect_some): void
	{
		if ($user === null) {
			Auth::logout();
		} else {
			$this->actingAs($user);
		}

		$query = Album::query()->select('albums.id');
		resolve(AlbumQueryPolicy::class)->appendCullingCuratorCondition($query, $user, AlbumPolicy::getUnlockedAlbumIDs());
		$sql = $query->toBase()->pluck('id')->sort()->values()->all();

		$gate = Album::query()->get()
			->filter(fn (Album $a) => Gate::check(AlbumPolicy::CAN_SEE_CULLING, [AbstractAlbum::class, $a]))
			->pluck('id')->sort()->values()->all();

		self::assertSame($gate, $sql, 'SQL curator condition diverges from AlbumPolicy::canSeeCulling()');
		self::assertSame($expect_some, $sql !== [], 'unexpected empty or non-empty selection');
	}
}
