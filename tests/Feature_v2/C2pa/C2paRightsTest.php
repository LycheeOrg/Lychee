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

namespace Tests\Feature_v2\C2pa;

use App\Contracts\Models\AbstractAlbum;
use App\Enum\C2paAccess;
use App\Models\Configs;
use App\Policies\AlbumPolicy;
use App\SmartAlbums\RecentAlbum;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use LycheeVerify\Contract\Status;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature_v2\Base\BaseApiWithDataTest;
use Tests\Traits\RequireSE;

/**
 * Feature 138, FR-138-09, FR-138-10 (S-138-19): who may see the Content
 * Credentials of a photo, in the album rights and the init config.
 *
 * `album4` is public, owned by `userLocked`.
 */
class C2paRightsTest extends BaseApiWithDataTest
{
	use RequireSE;

	protected function tearDown(): void
	{
		Configs::set('c2pa_enabled', true);
		Configs::set('c2pa_visibility', 'owner');
		$this->resetSe();
		parent::tearDown();
	}

	/**
	 * @return array<string,array{string,string,bool}>
	 */
	public static function visibility(): array
	{
		return [
			'guest level, guest' => ['guest', 'guest', true],
			'guest level, user' => ['guest', 'user', true],
			'authenticated level, guest' => ['authenticated', 'guest', false],
			'authenticated level, user' => ['authenticated', 'user', true],
			'owner level, guest' => ['owner', 'guest', false],
			'owner level, user' => ['owner', 'user', false],
			'owner level, owner' => ['owner', 'owner', true],
			'owner level, admin' => ['owner', 'admin', true],
			'admin level, owner' => ['admin', 'owner', false],
			'admin level, admin' => ['admin', 'admin', true],
		];
	}

	#[DataProvider('visibility')]
	public function testVisibilityLevels(string $level, string $who, bool $expected): void
	{
		Configs::set('c2pa_visibility', $level);

		self::assertSame($expected, $this->check($who));
	}

	public function testDefaultLevelIsTheOwner(): void
	{
		// Q-138-05 A: nothing new is shown to visitors until the administrator decides.
		self::assertFalse($this->check('guest'));
		self::assertFalse($this->check('user'));
		self::assertTrue($this->check('owner'));
	}

	public function testNoEditionIsNeeded(): void
	{
		// Q-138-04 C: every edition.
		$this->requireSe(Status::FREE_EDITION);
		Configs::set('c2pa_visibility', 'guest');

		self::assertTrue($this->check('guest'));
		self::assertTrue($this->check('admin'));
	}

	public function testNothingWithTheSwitchOff(): void
	{
		// D15: admins included.
		Configs::set('c2pa_enabled', false);
		Configs::set('c2pa_visibility', 'guest');

		self::assertFalse($this->check('admin'));
		self::assertFalse($this->check('owner'));
		self::assertFalse($this->check('guest'));
	}

	public function testAnAlbumTheUserCannotAccessShowsNothing(): void
	{
		Configs::set('c2pa_visibility', 'guest');
		// album3 belongs to userNoUpload and is shared with nobody.
		$this->actingAs($this->userMayUpload1);

		self::assertFalse(Gate::check(AlbumPolicy::CAN_SEE_C2PA, [AbstractAlbum::class, $this->album3]));
	}

	public function testAdminsNeedNoAlbum(): void
	{
		// The read request loads no album for admins (FR-138-11).
		$this->actingAs($this->admin);

		self::assertTrue(Gate::check(AlbumPolicy::CAN_SEE_C2PA, [AbstractAlbum::class, null, $this->photo4->id]));
	}

	/**
	 * In an album without owner, `owner` is the photo owner; the album-level
	 * right is optimistic for logged-in users (as FR-132-07).
	 */
	public function testOwnerInASmartAlbumIsThePhotoOwner(): void
	{
		$recent = RecentAlbum::getInstance();

		$this->actingAs($this->userLocked);
		self::assertTrue(Gate::check(AlbumPolicy::CAN_SEE_C2PA, [AbstractAlbum::class, $recent, $this->photo4->id]));

		$this->actingAs($this->userMayUpload1);
		self::assertFalse(Gate::check(AlbumPolicy::CAN_SEE_C2PA, [AbstractAlbum::class, $recent, $this->photo4->id]));
		self::assertTrue(Gate::check(AlbumPolicy::CAN_SEE_C2PA, [AbstractAlbum::class, $recent]));

		Auth::logout();
		self::assertFalse(Gate::check(AlbumPolicy::CAN_SEE_C2PA, [AbstractAlbum::class, $recent]));
	}

	public function testUnknownStoredLevelReadsAsOwner(): void
	{
		Configs::query()->where('key', '=', 'c2pa_visibility')->update(['value' => 'everybody']);
		resolve(\App\Repositories\ConfigManager::class)->invalidateCache();

		self::assertFalse($this->check('user'));
		self::assertTrue($this->check('owner'));
	}

	public function testAlbumHeadCarriesTheRight(): void
	{
		$response = $this->actingAs($this->userLocked)->getJsonWithData('Album::head', ['album_id' => $this->album4->id]);
		$this->assertOk($response);
		$response->assertJsonPath('resource.rights.can_see_c2pa', true);

		$response = $this->actingAs($this->userMayUpload1)->getJsonWithData('Album::head', ['album_id' => $this->album4->id]);
		$this->assertOk($response);
		$response->assertJsonPath('resource.rights.can_see_c2pa', false);
	}

	/**
	 * v8 applies the visibility level per photo in albums without an owner,
	 * as the server does.
	 */
	public function testInitSendsTheVisibilityLevel(): void
	{
		Configs::set('c2pa_visibility', 'authenticated');

		$response = $this->getJson('Gallery::Init');

		$this->assertOk($response);
		$response->assertJsonPath('c2pa_visibility', 'authenticated');
	}

	/**
	 * @return array<string,array{C2paAccess,bool,bool,bool,bool}>
	 */
	public static function levels(): array
	{
		return [
			'guest: anyone' => [C2paAccess::GUEST, false, false, false, true],
			'authenticated: not a guest' => [C2paAccess::AUTHENTICATED, false, false, false, false],
			'authenticated: a user' => [C2paAccess::AUTHENTICATED, true, false, false, true],
			'owner: not a mere user' => [C2paAccess::OWNER, true, false, false, false],
			'owner: the owner' => [C2paAccess::OWNER, true, true, false, true],
			'owner: an admin' => [C2paAccess::OWNER, true, false, true, true],
			'admin: not the owner' => [C2paAccess::ADMIN, true, true, false, false],
			'admin: an admin' => [C2paAccess::ADMIN, true, false, true, true],
		];
	}

	#[DataProvider('levels')]
	public function testLevelRule(C2paAccess $level, bool $is_logged_in, bool $is_owner, bool $is_admin, bool $expected): void
	{
		self::assertSame($expected, $level->allows($is_logged_in, $is_owner, $is_admin));
	}

	private function check(string $who, ?string $photo_id = null): bool
	{
		match ($who) {
			'guest' => Auth::logout(),
			'user' => $this->actingAs($this->userMayUpload1),
			'owner' => $this->actingAs($this->userLocked),
			'admin' => $this->actingAs($this->admin),
		};

		return Gate::check(AlbumPolicy::CAN_SEE_C2PA, [AbstractAlbum::class, $this->album4, $photo_id]);
	}
}
