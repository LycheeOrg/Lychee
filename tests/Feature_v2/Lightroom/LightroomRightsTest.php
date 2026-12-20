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

namespace Tests\Feature_v2\Lightroom;

use App\Contracts\Models\AbstractAlbum;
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
 * Feature 132, FR-132-07, FR-132-08, FR-132-09 (S-132-18): who may see a
 * Lightroom edit and export it as a preset, in the album rights.
 *
 * `album4` is public, owned by `userLocked`.
 */
class LightroomRightsTest extends BaseApiWithDataTest
{
	use RequireSE;

	protected function setUp(): void
	{
		parent::setUp();
		$this->requireSe();
	}

	protected function tearDown(): void
	{
		Configs::set('lightroom_enabled', true);
		Configs::set('lightroom_visibility', 'owner');
		Configs::set('lightroom_preset_export', 'owner');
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
			'authenticated level, guest' => ['authenticated', 'guest', false],
			'authenticated level, user' => ['authenticated', 'user', true],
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
		Configs::set('lightroom_visibility', $level);

		self::assertSame($expected, $this->check(AlbumPolicy::CAN_SEE_LIGHTROOM, $who));
	}

	/**
	 * @return array<string,array{string,string,bool}>
	 */
	public static function export(): array
	{
		return [
			'guest level, guest' => ['guest', 'guest', true],
			'authenticated level, guest' => ['authenticated', 'guest', false],
			'authenticated level, user' => ['authenticated', 'user', true],
			'owner level, user' => ['owner', 'user', false],
			'owner level, owner' => ['owner', 'owner', true],
			'admin level, owner' => ['admin', 'owner', false],
			'admin level, admin' => ['admin', 'admin', true],
			'none, owner' => ['none', 'owner', false],
			'none, admin' => ['none', 'admin', false],
		];
	}

	#[DataProvider('export')]
	public function testExportLevels(string $level, string $who, bool $expected): void
	{
		Configs::set('lightroom_visibility', 'guest');
		Configs::set('lightroom_preset_export', $level);

		self::assertSame($expected, $this->check(AlbumPolicy::CAN_EXPORT_LIGHTROOM_PRESET, $who));
	}

	public function testExportNeedsVisibility(): void
	{
		Configs::set('lightroom_visibility', 'admin');
		Configs::set('lightroom_preset_export', 'guest');

		self::assertFalse($this->check(AlbumPolicy::CAN_EXPORT_LIGHTROOM_PRESET, 'owner'));
		self::assertTrue($this->check(AlbumPolicy::CAN_EXPORT_LIGHTROOM_PRESET, 'admin'));
	}

	public function testNothingWithoutSupporterEdition(): void
	{
		// The free edition itself: a local licence must not turn the instance into SE.
		$this->requireSe(Status::FREE_EDITION);
		Configs::set('lightroom_visibility', 'guest');
		Configs::set('lightroom_preset_export', 'guest');

		self::assertFalse($this->check(AlbumPolicy::CAN_SEE_LIGHTROOM, 'admin'));
		self::assertFalse($this->check(AlbumPolicy::CAN_EXPORT_LIGHTROOM_PRESET, 'admin'));
	}

	public function testNothingWithTheSwitchOff(): void
	{
		Configs::set('lightroom_enabled', false);
		Configs::set('lightroom_visibility', 'guest');

		self::assertFalse($this->check(AlbumPolicy::CAN_SEE_LIGHTROOM, 'admin'));
		self::assertFalse($this->check(AlbumPolicy::CAN_SEE_LIGHTROOM, 'guest'));
	}

	public function testAnAlbumTheUserCannotAccessShowsNothing(): void
	{
		Configs::set('lightroom_visibility', 'guest');

		// album3 belongs to userNoUpload and is shared with nobody.
		$this->actingAs($this->userMayUpload1);
		self::assertFalse(Gate::check(AlbumPolicy::CAN_SEE_LIGHTROOM, [AbstractAlbum::class, $this->album3]));
	}

	/**
	 * Q-132-05 A: in an album without owner, `owner` is the photo owner; the
	 * album-level right is optimistic for logged-in users.
	 */
	public function testOwnerInASmartAlbumIsThePhotoOwner(): void
	{
		$recent = RecentAlbum::getInstance();

		$this->actingAs($this->userLocked);
		self::assertTrue(Gate::check(AlbumPolicy::CAN_SEE_LIGHTROOM, [AbstractAlbum::class, $recent, $this->photo4->id]));

		$this->actingAs($this->userMayUpload1);
		self::assertFalse(Gate::check(AlbumPolicy::CAN_SEE_LIGHTROOM, [AbstractAlbum::class, $recent, $this->photo4->id]));
		self::assertTrue(Gate::check(AlbumPolicy::CAN_SEE_LIGHTROOM, [AbstractAlbum::class, $recent]));

		Auth::logout();
		self::assertFalse(Gate::check(AlbumPolicy::CAN_SEE_LIGHTROOM, [AbstractAlbum::class, $recent]));
	}

	public function testAlbumHeadCarriesTheRights(): void
	{
		$response = $this->actingAs($this->userLocked)->getJsonWithData('Album::head', ['album_id' => $this->album4->id]);
		$this->assertOk($response);
		$response->assertJsonPath('resource.rights.can_see_lightroom', true);
		$response->assertJsonPath('resource.rights.can_export_lightroom_preset', true);

		$response = $this->actingAs($this->userMayUpload1)->getJsonWithData('Album::head', ['album_id' => $this->album4->id]);
		$this->assertOk($response);
		$response->assertJsonPath('resource.rights.can_see_lightroom', false);
		$response->assertJsonPath('resource.rights.can_export_lightroom_preset', false);
	}

	/**
	 * Q-132-18 A: v8 applies the visibility level per photo in smart albums,
	 * as the server does.
	 */
	public function testInitSendsTheVisibilityLevel(): void
	{
		Configs::set('lightroom_visibility', 'authenticated');

		$response = $this->getJson('Gallery::Init');

		$this->assertOk($response);
		$response->assertJsonPath('lightroom_visibility', 'authenticated');
	}

	/**
	 * Q-132-19 C: a regular album's photos are its owner's, so v8 reads the
	 * album's owner when a photo listing does not send the photo's; sent to
	 * logged-in users only, as `owner_name`.
	 */
	public function testAlbumHeadCarriesItsOwnerForLoggedInUsers(): void
	{
		$response = $this->actingAs($this->userMayUpload1)->getJsonWithData('Album::head', ['album_id' => $this->album4->id]);
		$this->assertOk($response);
		$response->assertJsonPath('resource.owner_id', $this->userLocked->id);

		Auth::logout();
		$response = $this->getJsonWithData('Album::head', ['album_id' => $this->album4->id]);
		$this->assertOk($response);
		$response->assertJsonPath('resource.owner_id', null);
	}

	private function check(string $ability, string $who, ?string $photo_id = null): bool
	{
		match ($who) {
			'guest' => Auth::logout(),
			'user' => $this->actingAs($this->userMayUpload1),
			'owner' => $this->actingAs($this->userLocked),
			'admin' => $this->actingAs($this->admin),
		};

		return Gate::check($ability, [AbstractAlbum::class, $this->album4, $photo_id]);
	}
}
