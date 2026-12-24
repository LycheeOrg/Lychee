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
use App\Events\TagAlbumSaved;
use App\Models\TagAlbum;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\Feature_v2\Base\BaseApiWithDataTest;

class TagAlbumSetCoverTest extends BaseApiWithDataTest
{
	public function testSetCoverTagAlbumDispatchesTagAlbumSavedEvent(): void
	{
		Event::fake([TagAlbumSaved::class, AlbumSaved::class]);

		$response = $this->actingAs($this->userMayUpload1)->postJson('Album::cover', [
			'album_id' => $this->tagAlbum1->id,
			'photo_id' => $this->photo1->id,
		]);
		$this->assertNoContent($response);

		Event::assertDispatched(TagAlbumSaved::class, fn (TagAlbumSaved $e): bool => $e->tag_album_ids === [$this->tagAlbum1->id]);
		Event::assertNotDispatched(AlbumSaved::class);
	}

	public function testSetCoverTagAlbumUnauthorizedForbidden(): void
	{
		$response = $this->postJson('Album::cover', []);
		$this->assertUnprocessable($response);

		$response = $this->postJson('Album::cover', [
			'album_id' => $this->tagAlbum1->id,
			'photo_id' => $this->photo1->id,
		]);
		$this->assertUnauthorized($response);

		$response = $this->actingAs($this->userNoUpload)->postJson('Album::cover', [
			'album_id' => $this->tagAlbum1->id,
			'photo_id' => $this->photo1->id,
		]);
		$this->assertForbidden($response);
	}

	public function testSetCoverTagAlbumAllowed(): void
	{
		$response = $this->actingAs($this->userMayUpload1)->postJson('Album::cover', []);
		$this->assertUnprocessable($response);

		// Set the cover ID
		$response = $this->postJson('Album::cover', [
			'album_id' => $this->tagAlbum1->id,
			'photo_id' => $this->photo1->id,
		]);
		$this->assertNoContent($response);

		$this->tagAlbum1->refresh();
		$this->assertEquals($this->photo1->id, $this->tagAlbum1->cover_id);

		$response = $this->getJsonWithData('Album::head', ['album_id' => $this->tagAlbum1->id]);
		$this->assertOk($response);
		$response->assertJson([
			'config' => [
				'is_base_album' => true,
				'is_model_album' => false,
			],
			'resource' => [
				'id' => $this->tagAlbum1->id,
				'cover_id' => $this->photo1->id,
			],
		]);

		// Unset the cover_id by toggling (same photo ID)
		$response = $this->postJson('Album::cover', [
			'album_id' => $this->tagAlbum1->id,
			'photo_id' => $this->photo1->id,
		]);
		$this->assertNoContent($response);

		$this->tagAlbum1->refresh();
		$this->assertNull($this->tagAlbum1->cover_id);

		$response = $this->getJsonWithData('Album::head', ['album_id' => $this->tagAlbum1->id]);
		$this->assertOk($response);
		$response->assertJson([
			'config' => [
				'is_base_album' => true,
				'is_model_album' => false,
			],
			'resource' => [
				'id' => $this->tagAlbum1->id,
				'cover_id' => null,
			],
		]);
	}

	public function testDeleteCoverPhotoNullifiesCoverId(): void
	{
		$this->actingAs($this->userMayUpload1);

		// Set the cover
		$response = $this->postJson('Album::cover', [
			'album_id' => $this->tagAlbum1->id,
			'photo_id' => $this->photo1->id,
		]);
		$this->assertNoContent($response);

		$this->tagAlbum1->refresh();
		$this->assertEquals($this->photo1->id, $this->tagAlbum1->cover_id);

		// Delete the photo (from_id is required by DeletePhotosRequest)
		$response = $this->deleteJson('Photo', [
			'photo_ids' => [$this->photo1->id],
			'from_id' => $this->album1->id,
		]);
		$this->assertNoContent($response);

		$this->tagAlbum1->refresh();
		$this->assertNull($this->tagAlbum1->cover_id);
	}

	/**
	 * photo1b does not carry the `test` tag, so it is
	 * not part of tagAlbum1.
	 */
	public function testSetCoverWithPhotoNotMatchingTagsIsForbidden(): void
	{
		$response = $this->actingAs($this->userMayUpload1)->postJson('Album::cover', [
			'album_id' => $this->tagAlbum1->id,
			'photo_id' => $this->photo1b->id,
		]);
		$this->assertForbidden($response);

		$this->assertNull($this->tagAlbum1->refresh()->cover_id);
	}

	/**
	 * userMayUpload2 may edit photo1 (through album1),
	 * hence also its tags. Carrying the tag of their own tag album does not
	 * let them show photo1 as its cover: the photo belongs to userMayUpload1.
	 */
	public function testSetCoverWithPhotoOfAnotherOwnerIsForbidden(): void
	{
		$tag_album = TagAlbum::factory()->owned_by($this->userMayUpload2)->of_tags([$this->tag_test])->create();

		$response = $this->actingAs($this->userMayUpload2)->postJson('Album::cover', [
			'album_id' => $tag_album->id,
			'photo_id' => $this->photo1->id,
		]);
		$this->assertForbidden($response);

		$this->assertNull($tag_album->refresh()->cover_id);
	}

	public function testAdminSetsCoverWithPhotoOfAnotherOwner(): void
	{
		$tag_album = TagAlbum::factory()->owned_by($this->admin)->of_tags([$this->tag_test])->create();

		$response = $this->actingAs($this->admin)->postJson('Album::cover', [
			'album_id' => $tag_album->id,
			'photo_id' => $this->photo1->id,
		]);
		$this->assertNoContent($response);

		$this->assertSame($this->photo1->id, $tag_album->refresh()->cover_id);
	}

	/**
	 * A cover that is not part of the tag album (set before the fix) can
	 * still be removed: removing it shows nothing.
	 */
	public function testUnsetCoverOfPhotoNotMatchingTagsAllowed(): void
	{
		DB::table('tag_albums')->where('id', '=', $this->tagAlbum1->id)->update(['cover_id' => $this->photo1b->id]);

		$response = $this->actingAs($this->userMayUpload1)->postJson('Album::cover', [
			'album_id' => $this->tagAlbum1->id,
			'photo_id' => $this->photo1b->id,
		]);
		$this->assertNoContent($response);

		$this->assertNull($this->tagAlbum1->refresh()->cover_id);
	}
}
