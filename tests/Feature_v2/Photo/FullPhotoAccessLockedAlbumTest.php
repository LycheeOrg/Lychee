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

namespace Tests\Feature_v2\Photo;

use App\Contracts\Models\AbstractAlbum;
use App\Models\AccessPermission;
use App\Models\Album;
use App\Models\Photo;
use App\Models\User;
use App\Policies\AlbumPolicy;
use App\Policies\PhotoPolicy;
use Illuminate\Support\Facades\Gate;
use Tests\Feature_v2\Base\BaseApiWithDataTest;

/**
 * The full-photo grant of a public, password-protected album counts for
 * whoever can access the album: once it is unlocked, or through a share,
 * owner aside. The password guards the access only.
 *
 * `subPhoto4` is listed in the public `subAlbum4`, whose share withholds
 * full-photo access, and is also put in `locked_album`, whose public share
 * grants it behind a password.
 */
class FullPhotoAccessLockedAlbumTest extends BaseApiWithDataTest
{
	private Album $locked_album;

	protected function setUp(): void
	{
		parent::setUp();
		$this->locked_album = Album::factory()->as_root()->owned_by($this->userLocked)->create();
		AccessPermission::factory()->public()->locked()->visible()->grants_full_photo()->for_album($this->locked_album)->create();
		$this->subPhoto4->albums()->attach($this->locked_album->id);
	}

	public function testGuestGetsNoFullPhotoThroughLockedAlbum(): void
	{
		self::assertFalse(Gate::check(AlbumPolicy::CAN_ACCESS_FULL_PHOTO, [AbstractAlbum::class, $this->locked_album]));
		self::assertFalse(Gate::check(PhotoPolicy::CAN_ACCESS_FULL_PHOTO, [Photo::class, $this->subPhoto4->fresh()]));
		self::assertNull($this->originalUrl());
	}

	public function testGuestGetsFullPhotoOnceUnlocked(): void
	{
		$this->assertNoContent($this->postJson('Album::unlock', ['album_id' => $this->locked_album->id, 'password' => 'password']));

		self::assertTrue(Gate::check(AlbumPolicy::CAN_ACCESS_FULL_PHOTO, [AbstractAlbum::class, $this->locked_album]));
		self::assertTrue(Gate::check(PhotoPolicy::CAN_ACCESS_FULL_PHOTO, [Photo::class, $this->subPhoto4->fresh()]));
		self::assertNotNull($this->originalUrl());
	}

	public function testUserGetsNoFullPhotoThroughLockedAlbum(): void
	{
		$this->actingAs($this->userMayUpload1);

		self::assertFalse(Gate::check(AlbumPolicy::CAN_ACCESS_FULL_PHOTO, [AbstractAlbum::class, $this->locked_album]));
		self::assertFalse(Gate::check(PhotoPolicy::CAN_ACCESS_FULL_PHOTO, [Photo::class, $this->subPhoto4->fresh()]));
		self::assertNull($this->originalUrl($this->userMayUpload1));
	}

	public function testUserGetsFullPhotoOnceUnlocked(): void
	{
		$this->actingAs($this->userMayUpload1);
		resolve(AlbumPolicy::class)->unlock($this->locked_album);

		self::assertTrue(Gate::check(AlbumPolicy::CAN_ACCESS_FULL_PHOTO, [AbstractAlbum::class, $this->locked_album]));
		self::assertTrue(Gate::check(PhotoPolicy::CAN_ACCESS_FULL_PHOTO, [Photo::class, $this->subPhoto4->fresh()]));
		self::assertNotNull($this->originalUrl($this->userMayUpload1));
	}

	/**
	 * A share that withholds full-photo access gives no right to the public
	 * full-photo grant behind the password.
	 */
	public function testShareOpensPublicFullPhotoWithoutUnlocking(): void
	{
		AccessPermission::factory()->for_user($this->userNoUpload)->for_album($this->locked_album)->visible()->create();
		$this->actingAs($this->userNoUpload);

		self::assertTrue(Gate::check(AlbumPolicy::CAN_ACCESS_FULL_PHOTO, [AbstractAlbum::class, $this->locked_album->fresh()]));
		self::assertTrue(Gate::check(PhotoPolicy::CAN_ACCESS_FULL_PHOTO, [Photo::class, $this->subPhoto4->fresh()]));
		self::assertNotNull($this->originalUrl($this->userNoUpload));
	}

	public function testOwnerKeepsFullPhoto(): void
	{
		$this->actingAs($this->userLocked);

		self::assertTrue(Gate::check(AlbumPolicy::CAN_ACCESS_FULL_PHOTO, [AbstractAlbum::class, $this->locked_album]));
		self::assertNotNull($this->originalUrl($this->userLocked));
	}

	/**
	 * `subPhoto4`'s original URL as listed in `subAlbum4`; null when downgraded.
	 */
	private function originalUrl(?User $user = null): ?string
	{
		$request = $user === null ? $this : $this->actingAs($user);
		$response = $request->getJsonWithData('Album::photos', ['album_id' => $this->subAlbum4->id]);
		$this->assertOk($response);
		$photo = collect($response->json('photos'))->firstWhere('id', $this->subPhoto4->id);
		self::assertIsArray($photo, 'subPhoto4 is listed');

		return $photo['size_variants']['original']['url'] ?? null;
	}
}
