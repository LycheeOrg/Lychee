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

namespace Tests\Feature_v2\Album;

use App\Contracts\Models\AbstractAlbum;
use App\Models\AccessPermission;
use App\Models\Album;
use App\Models\Configs;
use App\Policies\AlbumPolicy;
use Illuminate\Support\Facades\Gate;
use Tests\Feature_v2\Base\BaseApiWithDataTest;
use Tests\Traits\RequirePro;

/**
 * The grants of a public, password-protected album count for whoever can
 * access it: the password guards the access only. A share opens them without
 * the password, even when the share itself does not carry them. A guest or a
 * user without a share gets them once the album is unlocked.
 */
class LockedPublicGrantsTest extends BaseApiWithDataTest
{
	use RequirePro;

	private Album $locked_album;

	protected function setUp(): void
	{
		parent::setUp();
		Configs::set('culling_enabled', true);
		$this->locked_album = Album::factory()->as_root()->owned_by($this->userLocked)->create();
		AccessPermission::factory()->public()->locked()->visible()->grants_download()->for_album($this->locked_album)
			->create(['grants_highlight' => true, 'grants_cull' => true]);
		AccessPermission::factory()->for_user($this->userNoUpload)->for_album($this->locked_album)->visible()->create();
		$this->locked_album->refresh();
	}

	protected function tearDown(): void
	{
		Configs::set('culling_enabled', false);
		$this->resetPro();
		parent::tearDown();
	}

	public function testShareGetsPublicGrantsWithoutUnlocking(): void
	{
		$this->requirePro();
		$this->actingAs($this->userNoUpload);

		self::assertTrue(Gate::check(AlbumPolicy::CAN_ACCESS, [AbstractAlbum::class, $this->locked_album]));
		self::assertTrue(Gate::check(AlbumPolicy::CAN_DOWNLOAD, [AbstractAlbum::class, $this->locked_album]));
		self::assertTrue(Gate::check(AlbumPolicy::CAN_HIGHLIGHT, [AbstractAlbum::class, $this->locked_album]));
		self::assertTrue(Gate::check(AlbumPolicy::CAN_CULL, [AbstractAlbum::class, $this->locked_album]));
	}

	public function testUserWithoutShareGetsPublicGrantsOnlyOnceUnlocked(): void
	{
		$this->requirePro();
		$this->actingAs($this->userMayUpload1);

		self::assertFalse(Gate::check(AlbumPolicy::CAN_DOWNLOAD, [AbstractAlbum::class, $this->locked_album]));
		self::assertFalse(Gate::check(AlbumPolicy::CAN_HIGHLIGHT, [AbstractAlbum::class, $this->locked_album]));
		self::assertFalse(Gate::check(AlbumPolicy::CAN_CULL, [AbstractAlbum::class, $this->locked_album]));

		resolve(AlbumPolicy::class)->unlock($this->locked_album);

		self::assertTrue(Gate::check(AlbumPolicy::CAN_DOWNLOAD, [AbstractAlbum::class, $this->locked_album]));
		self::assertTrue(Gate::check(AlbumPolicy::CAN_HIGHLIGHT, [AbstractAlbum::class, $this->locked_album]));
		self::assertTrue(Gate::check(AlbumPolicy::CAN_CULL, [AbstractAlbum::class, $this->locked_album]));
	}

	public function testGuestGetsPublicGrantsOnlyOnceUnlocked(): void
	{
		self::assertFalse(Gate::check(AlbumPolicy::CAN_DOWNLOAD, [AbstractAlbum::class, $this->locked_album]));
		self::assertFalse(Gate::check(AlbumPolicy::CAN_HIGHLIGHT, [AbstractAlbum::class, $this->locked_album]));

		$this->assertNoContent($this->postJson('Album::unlock', ['album_id' => $this->locked_album->id, 'password' => 'password']));

		self::assertTrue(Gate::check(AlbumPolicy::CAN_DOWNLOAD, [AbstractAlbum::class, $this->locked_album]));
		self::assertTrue(Gate::check(AlbumPolicy::CAN_HIGHLIGHT, [AbstractAlbum::class, $this->locked_album]));
	}
}
