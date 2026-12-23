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

namespace Tests\Feature_v2\C2pa;

use App\Actions\Photo\C2pa\MarkC2paFileModified;
use App\Actions\Photo\C2pa\SaveC2paVerdict;
use App\Actions\Photo\PurgeTrash;
use App\DTO\ImageDimension;
use App\Enum\C2paFailure;
use App\Enum\C2paState;
use App\Enum\C2paTrustList;
use App\Enum\SizeVariantType;
use App\Metadata\C2pa\C2paVerdict;
use App\Models\Photo;
use App\Models\PhotoC2pa;
use Illuminate\Support\Facades\Bus;
use Tests\Feature_v2\Base\BaseApiWithDataTest;

/**
 * Feature 138, FR-138-05, FR-138-19: the verdict keeps its state when Lychee
 * rewrites the checked file and says so (S-138-11); it goes with the photo
 * (S-138-18).
 */
class MarkC2paFileModifiedTest extends BaseApiWithDataTest
{
	public function testRewrittenOriginalIsFlaggedAndTheVerdictKept(): void
	{
		$this->store($this->photo1, C2paState::TRUSTED);
		$checked_at = $this->row($this->photo1)->updated_at;
		$this->travel(1)->hours();

		$this->marker()->do($this->photo1, SizeVariantType::ORIGINAL);

		$row = $this->row($this->photo1);
		self::assertTrue($row->is_file_modified);
		self::assertSame(C2paState::TRUSTED, $row->state);
		self::assertSame(C2paTrustList::OFFICIAL, $row->trust_list);
		self::assertTrue($row->updated_at->equalTo($checked_at), 'the time of the check is kept');
	}

	public function testOtherVariantsDoNotFlag(): void
	{
		$this->store($this->photo1, C2paState::VALID);

		$this->marker()->do($this->photo1, SizeVariantType::MEDIUM);
		$this->marker()->do($this->photo1, SizeVariantType::RAW);

		self::assertFalse($this->row($this->photo1)->is_file_modified);
	}

	public function testPhotoWithRawVariantIsFlaggedByItsRawFileOnly(): void
	{
		// D2: the file that was checked is the RAW upload; the original is a conversion of it.
		$this->photo1->size_variants->create(SizeVariantType::RAW, 'raw/c2pa-test.dng', new ImageDimension(10, 10), 100);
		$photo = Photo::query()->with('size_variants')->findOrFail($this->photo1->id);
		$this->store($photo, C2paState::TRUSTED);

		$this->marker()->do($photo, SizeVariantType::ORIGINAL);
		self::assertFalse($this->row($photo)->is_file_modified);

		$this->marker()->do($photo, SizeVariantType::RAW);
		self::assertTrue($this->row($photo)->is_file_modified);
	}

	public function testAllFlagsEveryPhotoWhateverItsVariants(): void
	{
		$this->photo1->size_variants->create(SizeVariantType::RAW, 'raw/c2pa-test.dng', new ImageDimension(10, 10), 100);
		$this->store($this->photo1, C2paState::TRUSTED);
		$this->store($this->photo2, C2paState::INVALID);

		$this->marker()->all([$this->photo1->id, $this->photo2->id, $this->photo3->id]);

		self::assertTrue($this->row($this->photo1)->is_file_modified);
		self::assertTrue($this->row($this->photo2)->is_file_modified);
		self::assertNull(PhotoC2pa::query()->find($this->photo3->id), 'a photo that was never checked gets no row');
	}

	public function testNothingToFlagIsNotAnError(): void
	{
		$this->marker()->do($this->photo1, SizeVariantType::ORIGINAL);
		$this->marker()->all([]);

		self::assertNull(PhotoC2pa::query()->find($this->photo1->id));
	}

	public function testFailureNeverReachesTheCaller(): void
	{
		// The rewrite it follows is done: it must not be reported as failed for a flag.
		$this->store($this->photo1, C2paState::TRUSTED);
		$marker = new class() extends MarkC2paFileModified {
			protected function mark(array $photo_ids): void
			{
				throw new \RuntimeException('the database blew up');
			}
		};

		$marker->do($this->photo1, SizeVariantType::ORIGINAL);
		$marker->all([$this->photo1->id]);

		self::assertFalse($this->row($this->photo1)->is_file_modified);
	}

	public function testReplacingTheVerdictAtImportResetsTheFlag(): void
	{
		$this->store($this->photo1, C2paState::TRUSTED);
		$this->marker()->do($this->photo1, SizeVariantType::ORIGINAL);

		resolve(SaveC2paVerdict::class)->do($this->photo1->id, new C2paVerdict(C2paState::NONE), is_upload_check: true, is_file_modified: false);

		self::assertFalse($this->row($this->photo1)->is_file_modified);
	}

	public function testTrashKeepsTheRowAndThePurgeDeletesIt(): void
	{
		Bus::fake();
		$this->store($this->photo1b, C2paState::VALID);

		$response = $this->actingAs($this->userMayUpload1)->deleteJson('Photo', [
			'photo_ids' => [$this->photo1b->id],
			'from_id' => $this->album1->id,
		]);
		$this->assertNoContent($response);
		self::assertNotNull(PhotoC2pa::query()->find($this->photo1b->id), 'a restored photo keeps its verdict');

		new PurgeTrash()->run();

		$this->assertDatabaseMissing('photos', ['id' => $this->photo1b->id]);
		$this->assertDatabaseMissing('photo_c2pa', ['photo_id' => $this->photo1b->id]);
	}

	public function testFailureRowIsFlaggedToo(): void
	{
		// Whatever the row says, the file is no longer the one that was looked at.
		resolve(SaveC2paVerdict::class)->do($this->photo1->id, C2paVerdict::failed(C2paFailure::TIMEOUT), is_upload_check: true, is_file_modified: false);

		$this->marker()->do($this->photo1, SizeVariantType::ORIGINAL);

		self::assertTrue($this->row($this->photo1)->is_file_modified);
	}

	private function marker(): MarkC2paFileModified
	{
		return resolve(MarkC2paFileModified::class);
	}

	private function store(Photo $photo, C2paState $state): void
	{
		resolve(SaveC2paVerdict::class)->do(
			$photo->id,
			new C2paVerdict($state, $state === C2paState::TRUSTED ? C2paTrustList::OFFICIAL : null),
			is_upload_check: true,
			is_file_modified: false,
		);
	}

	private function row(Photo $photo): PhotoC2pa
	{
		return PhotoC2pa::query()->findOrFail($photo->id);
	}
}
