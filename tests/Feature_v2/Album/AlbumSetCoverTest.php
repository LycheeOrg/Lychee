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

use App\Events\AlbumSaved;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\Feature_v2\Base\BaseApiWithDataTest;

class AlbumSetCoverTest extends BaseApiWithDataTest
{
	public function testSetCoverAlbumDispatchesAlbumSavedEvent(): void
	{
		Event::fake([AlbumSaved::class]);

		$response = $this->actingAs($this->userMayUpload1)->postJson('Album::cover', [
			'album_id' => $this->album1->id,
			'photo_id' => $this->photo1->id,
		]);
		$this->assertNoContent($response);

		Event::assertDispatched(AlbumSaved::class, fn (AlbumSaved $e): bool => in_array($this->album1->id, $e->album_ids));
	}

	public function testSetCoverAlbumUnauthorizedForbidden(): void
	{
		$response = $this->postJson('Album::cover', []);
		$this->assertUnprocessable($response);

		$response = $this->postJson('Album::cover', [
			'album_id' => $this->album1->id,
			'photo_id' => $this->photo1->id,
		]);
		$this->assertUnauthorized($response);

		$response = $this->actingAs($this->userNoUpload)->postJson('Album::cover', [
			'album_id' => $this->album1->id,
			'photo_id' => $this->photo1->id,
		]);
		$this->assertForbidden($response);
	}

	public function testSetCoverAlbumAllowed(): void
	{
		$response = $this->actingAs($this->userMayUpload1)->postJson('Album::cover', []);
		$this->assertUnprocessable($response);

		// Set the cover ID
		$response = $this->postJson('Album::cover', [
			'album_id' => $this->album1->id,
			'photo_id' => $this->photo1->id,
		]);
		$this->assertNoContent($response);

		$response = $this->getJsonWithData('Album::head', ['album_id' => $this->album1->id]);
		$this->assertOk($response);
		$response->assertJson([
			'config' => [
				'is_base_album' => true,
				'is_model_album' => true,
				'is_password_protected' => false,
				'is_search_accessible' => true,
			],
			'resource' => [
				'id' => $this->album1->id,
				'title' => $this->album1->title,
				'cover_id' => $this->photo1->id,
			],
		]);

		// Unset the cover_id with second user (with grants_edit).
		$response = $this->actingAs($this->userMayUpload2)->postJson('Album::cover', [
			'album_id' => $this->album1->id,
			'photo_id' => $this->photo1->id,
		]);
		$this->assertNoContent($response);

		$response = $this->getJsonWithData('Album::head', ['album_id' => $this->album1->id]);
		$this->assertOk($response);
		$response->assertJson([
			'config' => [
				'is_base_album' => true,
				'is_model_album' => true,
				'is_password_protected' => false,
				'is_search_accessible' => true,
			],
			'resource' => [
				'id' => $this->album1->id,
				'title' => $this->album1->title,
				'cover_id' => null,
			],
		]);
	}

	/**
	 * userMayUpload2 may edit photo1 (through album1)
	 * but cannot make it the cover of their own album2, where the asset
	 * endpoint would serve it to everyone who may access album2.
	 */
	public function testSetCoverWithPhotoOfAnotherAlbumIsForbidden(): void
	{
		$response = $this->actingAs($this->userMayUpload2)->postJson('Album::cover', [
			'album_id' => $this->album2->id,
			'photo_id' => $this->photo1->id,
		]);
		$this->assertForbidden($response);

		$this->assertNull($this->album2->refresh()->cover_id);
	}

	public function testSetCoverWithPhotoOfParentAlbumIsForbidden(): void
	{
		$response = $this->actingAs($this->userMayUpload1)->postJson('Album::cover', [
			'album_id' => $this->subAlbum1->id,
			'photo_id' => $this->photo1->id,
		]);
		$this->assertForbidden($response);

		$this->assertNull($this->subAlbum1->refresh()->cover_id);
	}

	public function testSetCoverWithUnsortedPhotoIsForbidden(): void
	{
		$response = $this->actingAs($this->userMayUpload1)->postJson('Album::cover', [
			'album_id' => $this->album1->id,
			'photo_id' => $this->photoUnsorted->id,
		]);
		$this->assertForbidden($response);

		$this->assertNull($this->album1->refresh()->cover_id);
	}

	public function testSetCoverWithPhotoOfDescendantAlbumAllowed(): void
	{
		$response = $this->actingAs($this->userMayUpload1)->postJson('Album::cover', [
			'album_id' => $this->album1->id,
			'photo_id' => $this->subPhoto1->id,
		]);
		$this->assertNoContent($response);

		$this->assertSame($this->subPhoto1->id, $this->album1->refresh()->cover_id);
	}

	/**
	 * A cover that is not part of the album (set before the fix) can still
	 * be removed: removing it shows nothing.
	 */
	public function testUnsetCoverOfPhotoOutsideAlbumAllowed(): void
	{
		DB::table('albums')->where('id', '=', $this->album2->id)->update(['cover_id' => $this->photo1->id]);

		$response = $this->actingAs($this->userMayUpload2)->postJson('Album::cover', [
			'album_id' => $this->album2->id,
			'photo_id' => $this->photo1->id,
		]);
		$this->assertNoContent($response);

		$this->assertNull($this->album2->refresh()->cover_id);
	}
}