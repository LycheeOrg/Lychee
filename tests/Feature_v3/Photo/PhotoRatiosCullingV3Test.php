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

namespace Tests\Feature_v3\Photo;

use App\Constants\PhotoAlbum as PA;
use App\Models\Album;
use App\Models\Photo;
use Illuminate\Support\Facades\DB;
use Tests\Feature_v3\Base\BaseApiWithDataTest;

/**
 * Feature 129, FR-129-01, FR-129-08, API-129-04: the v3 ratio tier of a
 * regular album reads its own `photo_album` row.
 */
class PhotoRatiosCullingV3Test extends BaseApiWithDataTest
{
	public function testHighlightIsTheAlbumRows(): void
	{
		$x = Album::factory()->as_root()->owned_by($this->userMayUpload1)->create();
		$y = Album::factory()->as_root()->owned_by($this->userMayUpload1)->create();
		$photo = Photo::factory()->owned_by($this->userMayUpload1)->create();
		$photo->albums()->attach([$x->id, $y->id]);
		DB::table(PA::PHOTO_ALBUM)->where(PA::PHOTO_ID, '=', $photo->id)->where(PA::ALBUM_ID, '=', $y->id)->update(['is_highlighted' => true]);
		DB::table('photos')->where('id', '=', $photo->id)->update(['is_highlighted' => true]);

		$response = $this->actingAs($this->userMayUpload1)->getJsonV3("Albums/{$x->id}/Photos");
		$this->assertOk($response);
		self::assertSame([false], $response->json('is_highlighteds'));

		$response = $this->actingAs($this->userMayUpload1)->getJsonV3("Albums/{$y->id}/Photos");
		$this->assertOk($response);
		self::assertSame([true], $response->json('is_highlighteds'));
	}
}
