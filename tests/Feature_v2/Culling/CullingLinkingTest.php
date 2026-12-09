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
use App\Enum\CullStatus;
use App\Models\AccessPermission;
use App\Models\Album;
use App\Models\Photo;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Constants\TestConstants;
use Tests\Feature_v2\Base\BaseApiWithDataTest;

/**
 * Feature 129, FR-129-09, FR-129-10, NFR-129-02, S-129-12, S-129-18,
 * S-129-28, S-129-31, T-129-14 … 16: linking photos keeps the per-album values
 * and `photos.is_highlighted` follows the rows.
 */
class CullingLinkingTest extends BaseApiWithDataTest
{
	private const CULLED = ['is_highlighted' => true, 'cull_status' => CullStatus::PICKED->value, 'colour_label' => 'green'];
	private const CLEAN = ['is_highlighted' => false, 'cull_status' => CullStatus::UNFLAGGED->value, 'colour_label' => null];

	public function testMoveCarriesTheValues(): void
	{
		$z = $this->album();
		$this->setRow($this->photo1, $this->album1, self::CULLED);

		$response = $this->actingAs($this->userMayUpload1)->postJson('Photo::move', ['photo_ids' => [$this->photo1->id], 'from_id' => $this->album1->id, 'album_id' => $z->id]);
		$this->assertNoContent($response);

		self::assertSame(self::CULLED, $this->row($this->photo1, $z));
		self::assertNull($this->row($this->photo1, $this->album1));
		self::assertTrue($this->photo1->fresh()->is_highlighted);
	}

	/**
	 * Q-129-35: an existing destination row is never overwritten.
	 */
	public function testMoveOntoAPhotoTheDestinationHoldsKeepsItsRow(): void
	{
		$z = $this->album();
		$this->photo1->albums()->attach($z->id);
		$own = ['is_highlighted' => false, 'cull_status' => CullStatus::REJECTED->value, 'colour_label' => 'red'];
		$this->setRow($this->photo1, $z, $own);
		$this->setRow($this->photo1, $this->album1, self::CULLED);

		$response = $this->actingAs($this->userMayUpload1)->postJson('Photo::move', ['photo_ids' => [$this->photo1->id], 'from_id' => $this->album1->id, 'album_id' => $z->id]);
		$this->assertNoContent($response);

		self::assertSame($own, $this->row($this->photo1, $z));
		self::assertNull($this->row($this->photo1, $this->album1));
	}

	public function testMoveToRootDropsTheValues(): void
	{
		$this->setRow($this->photo1, $this->album1, self::CULLED);
		$this->syncDerived($this->photo1, true);

		$response = $this->actingAs($this->userMayUpload1)->postJson('Photo::move', ['photo_ids' => [$this->photo1->id], 'from_id' => $this->album1->id, 'album_id' => null]);
		$this->assertNoContent($response);

		self::assertSame(0, DB::table(PA::PHOTO_ALBUM)->where(PA::PHOTO_ID, '=', $this->photo1->id)->count());
		self::assertFalse($this->photo1->fresh()->is_highlighted);
	}

	public function testCopyWithASourceCarriesTheValues(): void
	{
		$z = $this->album();
		$this->setRow($this->photo1, $this->album1, self::CULLED);

		$response = $this->actingAs($this->userMayUpload1)->postJson('Photo::copy', ['photo_ids' => [$this->photo1->id], 'album_id' => $z->id, 'from_id' => $this->album1->id]);
		$this->assertNoContent($response);

		self::assertSame(self::CULLED, $this->row($this->photo1, $z));
		self::assertSame(self::CULLED, $this->row($this->photo1, $this->album1));
	}

	public function testCopyWithoutASourceStartsClean(): void
	{
		$z = $this->album();
		$this->setRow($this->photo1, $this->album1, self::CULLED);

		$response = $this->actingAs($this->userMayUpload1)->postJson('Photo::copy', ['photo_ids' => [$this->photo1->id], 'album_id' => $z->id]);
		$this->assertNoContent($response);

		self::assertSame(self::CLEAN, $this->row($this->photo1, $z));
	}

	public function testCopyIntoAnAlbumHoldingThePhotoKeepsItsValues(): void
	{
		$this->setRow($this->photo1, $this->album1, self::CULLED);

		$response = $this->actingAs($this->userMayUpload1)->postJson('Photo::copy', ['photo_ids' => [$this->photo1->id], 'album_id' => $this->album1->id]);
		$this->assertNoContent($response);

		self::assertSame(self::CULLED, $this->row($this->photo1, $this->album1));
	}

	public function testCopyFromAnInaccessibleAlbumIsForbidden(): void
	{
		$z = Album::factory()->as_root()->owned_by($this->userMayUpload2)->create();

		$response = $this->actingAs($this->userMayUpload2)->postJson('Photo::copy', ['photo_ids' => [$this->photo2->id], 'album_id' => $z->id, 'from_id' => $this->album3->id]);
		$this->assertForbidden($response);
	}

	/**
	 * Q-129-35: the values travel whoever links, even a user who does not
	 * receive them in the source.
	 */
	public function testCopyByAUserWithoutTheValuesCarriesEverything(): void
	{
		// userMayUpload2 owns album2; give them access to album1 with move rights but no edit,
		// so under `editor` they do not receive album1's culling values (Q-129-32).
		AccessPermission::query()->where('id', '=', $this->perm1->id)->update(['grants_edit' => false]);
		$z = $this->album2;
		$this->setRow($this->photo1, $this->album1, self::CULLED);

		$response = $this->actingAs($this->userMayUpload2)->postJson('Photo::copy', ['photo_ids' => [$this->photo1->id], 'album_id' => $z->id, 'from_id' => $this->album1->id]);
		$this->assertNoContent($response);

		self::assertSame(self::CULLED, $this->row($this->photo1, $z));
	}

	public function testMergeCarriesTheValuesFirstOriginWins(): void
	{
		$target = $this->album();
		$first = $this->album();
		$second = $this->album();
		$photo = Photo::factory()->owned_by($this->userMayUpload1)->create();
		$photo->albums()->attach([$first->id, $second->id]);
		$this->setRow($photo, $first, ['is_highlighted' => false, 'cull_status' => CullStatus::REJECTED->value, 'colour_label' => 'blue']);
		$this->setRow($photo, $second, self::CULLED);

		$response = $this->actingAs($this->userMayUpload1)->postJson('Album::merge', ['album_id' => $target->id, 'album_ids' => [$second->id, $first->id]]);
		$this->assertNoContent($response);

		self::assertSame(self::CULLED, $this->row($photo, $target));
	}

	/**
	 * Q-129-35: a merge does not overwrite the target's own row either.
	 */
	public function testMergeOntoAPhotoTheTargetHoldsKeepsItsRow(): void
	{
		$target = $this->album();
		$origin = $this->album();
		$photo = Photo::factory()->owned_by($this->userMayUpload1)->create();
		$photo->albums()->attach([$target->id, $origin->id]);
		$own = ['is_highlighted' => false, 'cull_status' => CullStatus::REJECTED->value, 'colour_label' => 'blue'];
		$this->setRow($photo, $target, $own);
		$this->setRow($photo, $origin, self::CULLED);

		$response = $this->actingAs($this->userMayUpload1)->postJson('Album::merge', ['album_id' => $target->id, 'album_ids' => [$origin->id]]);
		$this->assertNoContent($response);

		self::assertSame($own, $this->row($photo, $target));
	}

	public function testTrashingTheLastHighlightedRowClearsThePhoto(): void
	{
		$y = $this->album();
		$this->photo1->albums()->attach($y->id);
		$this->setRow($this->photo1, $this->album1, self::CULLED);
		$this->syncDerived($this->photo1, true);

		$response = $this->actingAs($this->userMayUpload1)->deleteJson('Photo', ['photo_ids' => [$this->photo1->id], 'from_id' => $this->album1->id]);
		$this->assertNoContent($response);

		self::assertNull($this->row($this->photo1, $this->album1));
		self::assertFalse($this->photo1->fresh()->is_highlighted);
	}

	public function testDeletingTheAlbumClearsThePhoto(): void
	{
		$x = $this->album();
		$y = $this->album();
		$photo = Photo::factory()->owned_by($this->userMayUpload1)->create();
		$photo->albums()->attach([$x->id, $y->id]);
		$this->setRow($photo, $x, self::CULLED);
		$this->syncDerived($photo, true);

		$response = $this->actingAs($this->userMayUpload1)->deleteJson('Album', ['album_ids' => [$x->id]]);
		$this->assertNoContent($response);

		self::assertFalse($photo->fresh()->is_highlighted);
	}

	public function testUploadingADuplicateIntoTheSameAlbumKeepsItsRow(): void
	{
		$x = $this->album();
		$response = $this->actingAs($this->userMayUpload1)->upload('Photo', filename: TestConstants::SAMPLE_FILE_NIGHT_IMAGE, album_id: $x->id);
		$this->assertCreated($response);
		$photo_id = DB::table(PA::PHOTO_ALBUM)->where(PA::ALBUM_ID, '=', $x->id)->value(PA::PHOTO_ID);
		self::assertNotNull($photo_id);
		DB::table(PA::PHOTO_ALBUM)->where(PA::ALBUM_ID, '=', $x->id)->update(self::CULLED);

		$response = $this->actingAs($this->userMayUpload1)->upload('Photo', filename: TestConstants::SAMPLE_FILE_NIGHT_IMAGE, album_id: $x->id);
		self::assertContains($response->getStatusCode(), [200, 201, 409]);

		$row = DB::table(PA::PHOTO_ALBUM)->where(PA::ALBUM_ID, '=', $x->id)->where(PA::PHOTO_ID, '=', $photo_id)->first();
		self::assertNotNull($row);
		self::assertSame(CullStatus::PICKED->value, (int) $row->cull_status);
		self::assertSame('green', $row->colour_label);
	}

	public function testHighlightedSmartAlbumIsNoUploadTarget(): void
	{
		$response = $this->actingAs($this->userMayUpload1)->upload('Photo', filename: TestConstants::SAMPLE_FILE_NIGHT_IMAGE, album_id: 'highlighted');
		$this->assertUnprocessable($response);

		$response = $this->actingAs($this->admin)->getJsonWithData('Album::head', ['album_id' => 'highlighted']);
		$this->assertOk($response);
		$response->assertJsonPath('resource.rights.can_upload', false);
	}

	private function album(?User $owner = null): Album
	{
		return Album::factory()->as_root()->owned_by($owner ?? $this->userMayUpload1)->create();
	}

	/**
	 * @param array{is_highlighted:bool,cull_status:int,colour_label:string|null} $values
	 */
	private function setRow(Photo $photo, Album $album, array $values): void
	{
		DB::table(PA::PHOTO_ALBUM)->where(PA::PHOTO_ID, '=', $photo->id)->where(PA::ALBUM_ID, '=', $album->id)->update($values);
	}

	private function syncDerived(Photo $photo, bool $value): void
	{
		DB::table('photos')->where('id', '=', $photo->id)->update(['is_highlighted' => $value]);
	}

	/**
	 * @return array{is_highlighted:bool,cull_status:int,colour_label:string|null}|null
	 */
	private function row(Photo $photo, Album $album): ?array
	{
		$row = DB::table(PA::PHOTO_ALBUM)->where(PA::PHOTO_ID, '=', $photo->id)->where(PA::ALBUM_ID, '=', $album->id)->first();

		return $row === null ? null : [
			'is_highlighted' => (bool) $row->is_highlighted,
			'cull_status' => (int) $row->cull_status,
			'colour_label' => $row->colour_label,
		];
	}
}
