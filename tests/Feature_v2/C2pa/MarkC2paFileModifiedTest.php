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

use App\Actions\Photo\C2pa\C2paVerdictOfPhoto;
use App\Actions\Photo\C2pa\MarkC2paFileModified;
use App\Actions\Photo\C2pa\SaveC2paVerdict;
use App\Actions\Photo\PurgeTrash;
use App\DTO\ImageDimension;
use App\Enum\C2paFailure;
use App\Enum\C2paState;
use App\Enum\C2paTrustList;
use App\Enum\SizeVariantType;
use App\Metadata\C2pa\C2paVerdict;
use App\Models\PhotoC2pa;
use App\Models\SizeVariant;
use Illuminate\Support\Facades\Bus;
use Tests\Feature_v2\Base\BaseApiWithDataTest;

/**
 * Feature 138, FR-138-05, FR-138-19: the verdict keeps its state when Lychee
 * rewrites the checked file and says so (S-138-11); it goes with the file
 * (D16, S-138-18).
 */
class MarkC2paFileModifiedTest extends BaseApiWithDataTest
{
	public function testRewrittenOriginalIsFlaggedAndTheVerdictKept(): void
	{
		$original = $this->photo1->size_variants->getOriginal();
		$this->store($original, C2paState::TRUSTED);
		$checked_at = $this->row($original)->updated_at;
		$this->travel(1)->hours();

		$this->marker()->do($original);

		$row = $this->row($original);
		self::assertTrue($row->is_file_modified);
		self::assertSame(C2paState::TRUSTED, $row->state);
		self::assertSame(C2paTrustList::OFFICIAL, $row->trust_list);
		self::assertTrue($row->updated_at->equalTo($checked_at), 'the time of the check is kept');
	}

	public function testOtherVariantsDoNotFlag(): void
	{
		$original = $this->photo1->size_variants->getOriginal();
		$this->store($original, C2paState::VALID);

		$this->marker()->do($this->photo1->size_variants->getMedium());

		self::assertFalse($this->row($original)->is_file_modified);
		self::assertSame(1, PhotoC2pa::query()->count(), 'a variant that was never checked gets no row');
	}

	public function testOnlyTheRewrittenFileIsFlagged(): void
	{
		// D2, D16: the file checked is the RAW upload; the original is a conversion of it.
		$raw = $this->photo1->size_variants->create(SizeVariantType::RAW, 'raw/c2pa-test.dng', new ImageDimension(10, 10), 100);
		$this->store($raw, C2paState::TRUSTED);

		$this->marker()->do($this->photo1->size_variants->getOriginal());
		self::assertFalse($this->row($raw)->is_file_modified);

		$this->marker()->do($raw);
		self::assertTrue($this->row($raw)->is_file_modified);
	}

	public function testTheVerdictMovesToTheRecreatedOriginalFlagged(): void
	{
		// Rotate re-creates every size variant (FR-138-05).
		$original = $this->photo1->size_variants->getOriginal();
		$this->store($original, C2paState::TRUSTED);
		$taken = $this->marker()->takeVerdict($this->photo1);
		self::assertNotNull($taken);
		$this->photo1->size_variants->deleteAll();
		$recreated = $this->photo1->size_variants->create(SizeVariantType::ORIGINAL, 'original/c2pa-rotated.jpg', new ImageDimension(10, 10), 100);

		$this->marker()->carryOver($taken, $recreated);

		self::assertNull(PhotoC2pa::query()->find($original->id), 'the row went with its variant');
		$row = $this->row($recreated);
		self::assertSame(C2paState::TRUSTED, $row->state);
		self::assertSame(C2paTrustList::OFFICIAL, $row->trust_list);
		self::assertTrue($row->is_upload_check);
		self::assertTrue($row->is_file_modified);
	}

	public function testNothingToFlagIsNotAnError(): void
	{
		$original = $this->photo1->size_variants->getOriginal();

		$this->marker()->do($original);
		self::assertNull($this->marker()->takeVerdict($this->photo1));
		$this->marker()->carryOver(null, $original);

		self::assertNull(PhotoC2pa::query()->find($original->id));
	}

	public function testFailureNeverReachesTheCaller(): void
	{
		// The rewrite it follows is done: it must not be reported as failed for a flag.
		$original = $this->photo1->size_variants->getOriginal();
		$this->store($original, C2paState::TRUSTED);
		$marker = new class(new C2paVerdictOfPhoto()) extends MarkC2paFileModified {
			protected function mark(array $size_variant_ids): void
			{
				throw new \RuntimeException('the database blew up');
			}
		};

		$marker->do($original);

		self::assertFalse($this->row($original)->is_file_modified);
	}

	public function testReplacingTheVerdictAtImportResetsTheFlag(): void
	{
		$original = $this->photo1->size_variants->getOriginal();
		$this->store($original, C2paState::TRUSTED);
		$this->marker()->do($original);

		resolve(SaveC2paVerdict::class)->do($original->id, new C2paVerdict(C2paState::NONE), is_upload_check: true, is_file_modified: false);

		self::assertFalse($this->row($original)->is_file_modified);
	}

	public function testTrashKeepsTheRowAndThePurgeDeletesIt(): void
	{
		Bus::fake();
		$original = $this->photo1b->size_variants->getOriginal();
		$this->store($original, C2paState::VALID);

		$response = $this->actingAs($this->userMayUpload1)->deleteJson('Photo', [
			'photo_ids' => [$this->photo1b->id],
			'from_id' => $this->album1->id,
		]);
		$this->assertNoContent($response);
		self::assertNotNull(PhotoC2pa::query()->find($original->id), 'a restored photo keeps its verdict');

		new PurgeTrash()->run();

		$this->assertDatabaseMissing('photos', ['id' => $this->photo1b->id]);
		$this->assertDatabaseMissing('photo_c2pa', ['size_variant_id' => $original->id]);
	}

	public function testFailureRowIsFlaggedToo(): void
	{
		// Whatever the row says, the file is no longer the one that was looked at.
		$original = $this->photo1->size_variants->getOriginal();
		resolve(SaveC2paVerdict::class)->do($original->id, C2paVerdict::failed(C2paFailure::TIMEOUT), is_upload_check: true, is_file_modified: false);

		$this->marker()->do($original);

		self::assertTrue($this->row($original)->is_file_modified);
	}

	private function marker(): MarkC2paFileModified
	{
		return resolve(MarkC2paFileModified::class);
	}

	private function store(SizeVariant $variant, C2paState $state): void
	{
		resolve(SaveC2paVerdict::class)->do(
			$variant->id,
			new C2paVerdict($state, $state === C2paState::TRUSTED ? C2paTrustList::OFFICIAL : null),
			is_upload_check: true,
			is_file_modified: false,
		);
	}

	private function row(SizeVariant $variant): PhotoC2pa
	{
		return PhotoC2pa::query()->findOrFail($variant->id);
	}
}
