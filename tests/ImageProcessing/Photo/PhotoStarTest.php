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

namespace Tests\ImageProcessing\Photo;

use App\Models\AccessPermission;
use Tests\Feature_v2\Base\BaseApiWithDataTest;

/**
 * Highlighting photos in an album (`POST /api/v2/Photo::highlight`).
 * Feature 129: the right comes from the album (edit or `grants_highlight`).
 */
class PhotoStarTest extends BaseApiWithDataTest
{
	public function testSetStarPhotoUnauthorizedForbidden(): void
	{
		$response = $this->postJson('Photo::highlight', []);
		$this->assertUnprocessable($response);

		$response = $this->postJson('Photo::highlight', [
			'album_id' => $this->album1->id,
			'photo_ids' => [$this->photo1->id],
			'is_highlighted' => true,
		]);
		$this->assertUnauthorized($response);

		$response = $this->actingAs($this->userNoUpload)->postJson('Photo::highlight', [
			'album_id' => $this->album1->id,
			'photo_ids' => [$this->photo1->id],
			'is_highlighted' => true,
		]);
		$this->assertForbidden($response);
	}

	public function testSetStarPhotoGuestWithPublicGrant(): void
	{
		AccessPermission::query()->where('id', '=', $this->perm4->id)->update(['grants_highlight' => true]);

		$response = $this->postJson('Photo::highlight', [
			'album_id' => $this->album4->id,
			'photo_ids' => [$this->photo4->id],
			'is_highlighted' => true,
		]);
		$this->assertNoContent($response);

		$response = $this->actingAs($this->userNoUpload)->postJson('Photo::highlight', [
			'album_id' => $this->album4->id,
			'photo_ids' => [$this->photo4->id],
			'is_highlighted' => true,
		]);
		$this->assertNoContent($response);
	}

	public function testSetStarPhotoWithoutPublicGrant(): void
	{
		$response = $this->actingAs($this->userNoUpload)->postJson('Photo::highlight', [
			'album_id' => $this->album4->id,
			'photo_ids' => [$this->photo4->id],
			'is_highlighted' => true,
		]);
		$this->assertForbidden($response);
	}

	public function testSetStarPhotoAuthorizedOwner(): void
	{
		$response = $this->actingAs($this->userMayUpload1)->postJson('Photo::highlight', []);
		$this->assertUnprocessable($response);

		$response = $this->actingAs($this->userMayUpload1)->postJson('Photo::highlight', [
			'album_id' => $this->album1->id,
			'photo_ids' => [$this->photo1->id],
			'is_highlighted' => true,
		]);
		$this->assertNoContent($response);

		$response = $this->actingAs($this->userMayUpload1)->getJsonWithData('Album::photos', ['album_id' => $this->album1->id]);
		$this->assertOk($response);
		$response->assertJson([
			'photos' => [
				[
					'id' => $this->photo1->id,
					'is_highlighted' => true,
				],
			],
		]);
	}
}
