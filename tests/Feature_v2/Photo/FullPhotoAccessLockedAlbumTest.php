<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2027 LycheeOrg.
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
use App\Models\Configs;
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
	 * A share gives access to the album, so its public full-photo grant counts
	 * without the password, even when the share itself does not carry it.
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
	 * Every v2 listing showing the photo through `subAlbum4` withholds the
	 * original from a guest and from a user without any right on the locked
	 * album, and gives it once the album is unlocked.
	 */
	public function testListingsWithholdOriginalUntilUnlocked(): void
	{
		Configs::set('timeline_page_enabled', '1');
		Configs::set('timeline_photos_public', '1');
		Configs::set('search_public', '1');

		foreach ([null, $this->userMayUpload1] as $user) {
			$who = $user === null ? 'guest' : 'user';
			if ($user !== null) {
				$this->actingAs($user);
			}
			session()->forget(AlbumPolicy::UNLOCKED_ALBUMS_SESSION_KEY);

			self::assertFalse(Gate::check(AlbumPolicy::CAN_ACCESS, [AbstractAlbum::class, $this->locked_album]));
			foreach ($this->listings() as $endpoint => $params) {
				self::assertNull($this->listedOriginalUrl($endpoint, $params), "{$endpoint} leaks the original to a {$who}");
			}

			resolve(AlbumPolicy::class)->unlock($this->locked_album);
			foreach ($this->listings() as $endpoint => $params) {
				self::assertNotNull($this->listedOriginalUrl($endpoint, $params), "{$endpoint} withholds the original from a {$who} after the unlock");
			}
		}
	}

	/**
	 * @return array<string,array<string,string>>
	 */
	private function listings(): array
	{
		return [
			'Album::photos' => ['album_id' => $this->subAlbum4->id],
			'Search' => ['terms' => base64_encode($this->subPhoto4->title)],
			'Timeline' => [],
		];
	}

	/**
	 * @param array<string,string> $params
	 */
	private function listedOriginalUrl(string $endpoint, array $params): ?string
	{
		$response = $this->getJsonWithData($endpoint, $params);
		$this->assertOk($response);
		$photo = collect($response->json('photos'))->firstWhere('id', $this->subPhoto4->id);
		self::assertIsArray($photo, "subPhoto4 is listed by {$endpoint}");

		return $photo['size_variants']['original']['url'] ?? null;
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
