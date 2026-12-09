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

namespace Tests\Feature_v2\Culling;

use App\Constants\PhotoAlbum as PA;
use App\Events\PhotoHighlightToggled;
use App\Models\AccessPermission;
use App\Models\Album;
use App\Models\Photo;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\Feature_v2\Base\BaseApiWithDataTest;

/**
 * Feature 129, FR-129-01, FR-129-06, FR-129-09, S-129-01, S-129-04 … 06,
 * S-129-13, T-129-12: highlight is stored per photo-in-album.
 */
class PhotoHighlightPerAlbumTest extends BaseApiWithDataTest
{
	public function testHighlightInOneAlbumLeavesTheOtherAlone(): void
	{
		$y = $this->secondAlbumWith($this->photo1);

		$response = $this->actingAs($this->userMayUpload1)->postJson('Photo::highlight', $this->payload($this->album1, [$this->photo1]));
		$this->assertNoContent($response);

		self::assertTrue($this->rowHighlight($this->photo1, $this->album1));
		self::assertFalse($this->rowHighlight($this->photo1, $y));
		self::assertTrue($this->photo1->fresh()->is_highlighted);
	}

	public function testHighlightedSmartAlbumFollowsTheAlbumRows(): void
	{
		$this->actingAs($this->userMayUpload1)->postJson('Photo::highlight', $this->payload($this->album1, [$this->photo1]));
		$response = $this->actingAs($this->userMayUpload1)->getJsonWithData('Album::photos', ['album_id' => 'highlighted']);
		$this->assertOk($response);
		self::assertContains($this->photo1->id, array_column($response->json('photos'), 'id'));

		$response = $this->actingAs($this->userMayUpload1)->postJson('Photo::highlight', $this->payload($this->album1, [$this->photo1], false));
		$this->assertNoContent($response);
		self::assertFalse($this->photo1->fresh()->is_highlighted);

		$response = $this->actingAs($this->userMayUpload1)->getJsonWithData('Album::photos', ['album_id' => 'highlighted']);
		$this->assertOk($response);
		self::assertNotContains($this->photo1->id, array_column($response->json('photos'), 'id'));
	}

	public function testUnhighlightingInOneAlbumKeepsTheDerivedValueWhenAnotherRowIsHighlighted(): void
	{
		$y = $this->secondAlbumWith($this->photo1);
		$this->actingAs($this->userMayUpload1)->postJson('Photo::highlight', $this->payload($this->album1, [$this->photo1]));
		$this->actingAs($this->userMayUpload1)->postJson('Photo::highlight', $this->payload($y, [$this->photo1]));

		$response = $this->actingAs($this->userMayUpload1)->postJson('Photo::highlight', $this->payload($this->album1, [$this->photo1], false));
		$this->assertNoContent($response);

		self::assertFalse($this->rowHighlight($this->photo1, $this->album1));
		self::assertTrue($this->photo1->fresh()->is_highlighted);
	}

	public function testAlbumMustBeRegular(): void
	{
		$response = $this->actingAs($this->userMayUpload1)->postJson('Photo::highlight', [
			'album_id' => $this->tagAlbum1->id,
			'photo_ids' => [$this->photo1->id],
			'is_highlighted' => true,
		]);
		$this->assertUnprocessable($response);

		$response = $this->actingAs($this->userMayUpload1)->postJson('Photo::highlight', [
			'album_id' => 'recent',
			'photo_ids' => [$this->photo1->id],
			'is_highlighted' => true,
		]);
		$this->assertUnprocessable($response);

		$response = $this->actingAs($this->userMayUpload1)->postJson('Photo::highlight', [
			'photo_ids' => [$this->photo1->id],
			'is_highlighted' => true,
		]);
		$this->assertUnprocessable($response);
	}

	public function testPhotoMustBeInTheAlbum(): void
	{
		$response = $this->actingAs($this->userMayUpload1)->postJson('Photo::highlight', $this->payload($this->album1, [$this->photo1, $this->subPhoto1]));
		$this->assertUnprocessable($response);
		self::assertFalse($this->rowHighlight($this->photo1, $this->album1));
	}

	public function testRights(): void
	{
		$response = $this->postJson('Photo::highlight', $this->payload($this->album1, [$this->photo1]));
		$this->assertUnauthorized($response);

		$response = $this->actingAs($this->userNoUpload)->postJson('Photo::highlight', $this->payload($this->album1, [$this->photo1]));
		$this->assertForbidden($response);

		$user = User::factory()->create();
		AccessPermission::factory()->for_user($user)->for_album($this->album1)->visible()->create(['grants_highlight' => true]);
		$response = $this->actingAs($user)->postJson('Photo::highlight', $this->payload($this->album1, [$this->photo1]));
		$this->assertNoContent($response);
		self::assertTrue($this->rowHighlight($this->photo1, $this->album1));
	}

	public function testGuestWithPublicHighlightGrant(): void
	{
		AccessPermission::query()->where('id', '=', $this->perm4->id)->update(['grants_highlight' => true]);

		$response = $this->postJson('Photo::highlight', $this->payload($this->album4, [$this->photo4]));
		$this->assertNoContent($response);
		self::assertTrue($this->rowHighlight($this->photo4, $this->album4));
	}

	public function testBucketKeyOfTheAlbumRowOnly(): void
	{
		$y = $this->secondAlbumWith($this->photo1);
		DB::table('base_albums')->whereIn('id', [$this->album1->id, $y->id])->update(['sorting_col' => 'is_highlighted', 'sorting_order' => 'DESC']);
		DB::table(PA::PHOTO_ALBUM)->where(PA::PHOTO_ID, '=', $this->photo1->id)->update(['bucket_key' => '0']);

		$response = $this->actingAs($this->userMayUpload1)->postJson('Photo::highlight', $this->payload($this->album1, [$this->photo1]));
		$this->assertNoContent($response);

		self::assertSame('1', $this->rowKey($this->photo1, $this->album1));
		self::assertSame('0', $this->rowKey($this->photo1, $y));
	}

	public function testEventCarriesTheAlbum(): void
	{
		Event::fake([PhotoHighlightToggled::class]);

		$this->actingAs($this->userMayUpload1)->postJson('Photo::highlight', $this->payload($this->album1, [$this->photo1]));

		Event::assertDispatched(PhotoHighlightToggled::class, fn (PhotoHighlightToggled $e): bool => $e->album_id === $this->album1->id && $e->photo_ids === [$this->photo1->id]);
	}

	/**
	 * @param Photo[] $photos
	 *
	 * @return array<string,mixed>
	 */
	private function payload(Album $album, array $photos, bool $is_highlighted = true): array
	{
		return [
			'album_id' => $album->id,
			'photo_ids' => array_map(fn (Photo $p) => $p->id, $photos),
			'is_highlighted' => $is_highlighted,
		];
	}

	private function secondAlbumWith(Photo $photo): Album
	{
		$album = Album::factory()->as_root()->owned_by($this->userMayUpload1)->create();
		$photo->albums()->attach($album->id);

		return $album;
	}

	private function rowHighlight(Photo $photo, Album $album): bool
	{
		return (bool) DB::table(PA::PHOTO_ALBUM)->where(PA::PHOTO_ID, '=', $photo->id)->where(PA::ALBUM_ID, '=', $album->id)->value('is_highlighted');
	}

	private function rowKey(Photo $photo, Album $album): ?string
	{
		return DB::table(PA::PHOTO_ALBUM)->where(PA::PHOTO_ID, '=', $photo->id)->where(PA::ALBUM_ID, '=', $album->id)->value('bucket_key');
	}
}
