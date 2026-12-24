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
use App\Policies\AlbumPolicy;
use Illuminate\Support\Facades\Gate;
use Tests\Constants\TestConstants;
use Tests\Feature_v2\Base\BaseApiWithDataTest;

/**
 * The upload grant of a public, password-protected album counts for whoever
 * can access the album: once it is unlocked, or through a share. The password
 * guards the access only.
 */
class UploadLockedAlbumTest extends BaseApiWithDataTest
{
	private Album $locked_album;

	protected function setUp(): void
	{
		parent::setUp();
		$this->locked_album = Album::factory()->as_root()->owned_by($this->userMayUpload1)->create();
		AccessPermission::factory()->public()->locked()->visible()->grants_upload()->for_album($this->locked_album)->create();
	}

	public function testGuestCannotUploadIntoLockedAlbum(): void
	{
		$response = $this->upload('Photo', filename: TestConstants::SAMPLE_FILE_NIGHT_IMAGE, album_id: $this->locked_album->id);
		$this->assertUnauthorized($response);

		$response = $this->postJson('Photo::fromUrl', [
			'album_id' => $this->locked_album->id,
			'urls' => ['https://example.com'],
		]);
		$this->assertUnauthorized($response);

		self::assertFalse(Gate::check(AlbumPolicy::CAN_UPLOAD, [AbstractAlbum::class, $this->locked_album]));
	}

	public function testGuestMayUploadOnceUnlocked(): void
	{
		$this->assertNoContent($this->postJson('Album::unlock', ['album_id' => $this->locked_album->id, 'password' => 'password']));

		$response = $this->getJsonWithData('Album::head', ['album_id' => $this->locked_album->id]);
		$this->assertOk($response);
		$response->assertJsonPath('resource.rights.can_upload', true);
	}

	public function testGuestMayUploadIntoPublicAlbumWithoutPassword(): void
	{
		$open_album = Album::factory()->as_root()->owned_by($this->userMayUpload1)->create();
		AccessPermission::factory()->public()->visible()->grants_upload()->for_album($open_album)->create();

		self::assertTrue(Gate::check(AlbumPolicy::CAN_UPLOAD, [AbstractAlbum::class, $open_album->fresh()]));
	}

	public function testUserCannotUploadOrImportIntoLockedAlbum(): void
	{
		$response = $this->actingAs($this->userMayUpload2)->upload('Photo', filename: TestConstants::SAMPLE_FILE_NIGHT_IMAGE, album_id: $this->locked_album->id);
		$this->assertForbidden($response);

		self::assertFalse(Gate::check(AlbumPolicy::CAN_UPLOAD, [AbstractAlbum::class, $this->locked_album]));
		self::assertFalse(Gate::check(AlbumPolicy::CAN_IMPORT_INTO, [AbstractAlbum::class, $this->locked_album]));
	}

	public function testUserMayUploadAndImportOnceUnlocked(): void
	{
		$this->actingAs($this->userMayUpload2);
		resolve(AlbumPolicy::class)->unlock($this->locked_album);

		self::assertTrue(Gate::check(AlbumPolicy::CAN_UPLOAD, [AbstractAlbum::class, $this->locked_album]));
		self::assertTrue(Gate::check(AlbumPolicy::CAN_IMPORT_INTO, [AbstractAlbum::class, $this->locked_album]));
	}

	/**
	 * A share gives access to the album, so the public upload grant counts
	 * without the password, even when the share itself does not grant upload.
	 */
	public function testShareOpensPublicUploadGrantWithoutUnlocking(): void
	{
		AccessPermission::factory()->for_user($this->userNoUpload)->for_album($this->locked_album)->visible()->create();

		$response = $this->actingAs($this->userNoUpload)->getJsonWithData('Album::head', ['album_id' => $this->locked_album->id]);
		$this->assertOk($response);
		$response->assertJsonPath('resource.rights.can_upload', true);

		$album = $this->locked_album->fresh();
		self::assertTrue(Gate::check(AlbumPolicy::CAN_UPLOAD, [AbstractAlbum::class, $album]));
		self::assertTrue(Gate::check(AlbumPolicy::CAN_IMPORT_INTO, [AbstractAlbum::class, $album]));
	}
}
