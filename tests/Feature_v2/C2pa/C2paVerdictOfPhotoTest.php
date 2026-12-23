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
use App\Actions\Photo\C2pa\SaveC2paVerdict;
use App\DTO\ImageDimension;
use App\Enum\C2paFailure;
use App\Enum\C2paState;
use App\Enum\SizeVariantType;
use App\Metadata\C2pa\C2paVerdict;
use App\Models\SizeVariant;
use Tests\Feature_v2\Base\BaseApiWithDataTest;

/**
 * Feature 138, D17 (Q-138-09 B): the verdict of a photo is the row of its
 * current ORIGINAL, else of its current RAW.
 */
class C2paVerdictOfPhotoTest extends BaseApiWithDataTest
{
	public function testTheOriginalsVerdict(): void
	{
		$this->store($this->photo1->size_variants->getOriginal(), C2paState::TRUSTED);

		self::assertSame(C2paState::TRUSTED, $this->verdicts()->of($this->photo1->id)?->state);
		self::assertTrue($this->verdicts()->hasManifest($this->photo1->id));
		self::assertNull($this->verdicts()->of($this->photo1b->id), 'a photo without a row has no verdict');
		self::assertFalse($this->verdicts()->hasManifest($this->photo1b->id));
	}

	public function testTheRawsVerdictWhenTheOriginalHasNone(): void
	{
		// D2: a RAW upload converted by Lychee; its original is a conversion.
		$this->store($this->raw(), C2paState::VALID);

		self::assertSame(C2paState::VALID, $this->verdicts()->of($this->photo1->id)?->state);
	}

	public function testTheOriginalWinsOverTheRaw(): void
	{
		// An image uploaded as a new version while the RAW of an earlier upload stayed current (S-138-25).
		$this->store($this->raw(), C2paState::TRUSTED);
		$this->store($this->photo1->size_variants->getOriginal(), C2paState::NONE);

		self::assertSame(C2paState::NONE, $this->verdicts()->of($this->photo1->id)?->state);
		self::assertFalse($this->verdicts()->hasManifest($this->photo1->id));
		self::assertSame([], $this->verdicts()->photosWithManifest([$this->photo1->id]));
	}

	public function testOlderAndPendingVersionsAreNotThePhotos(): void
	{
		$older = SizeVariant::factory()->for_photo($this->photo1)->create(['version' => 1]);
		$pending = SizeVariant::factory()->for_photo($this->photo1b)->create(['version' => SizeVariant::PENDING_VERSION]);
		$this->store($older, C2paState::TRUSTED);
		$this->store($pending, C2paState::TRUSTED);

		self::assertNull($this->verdicts()->of($this->photo1->id));
		self::assertNull($this->verdicts()->of($this->photo1b->id));
		self::assertSame([], $this->verdicts()->photosWithManifest([$this->photo1->id, $this->photo1b->id]));
	}

	public function testOtherFilesOfThePhotoAreNotItsVerdict(): void
	{
		$this->store($this->photo1->size_variants->getMedium(), C2paState::TRUSTED);

		self::assertNull($this->verdicts()->of($this->photo1->id));
	}

	public function testPhotosWithManifestPerPage(): void
	{
		$this->store($this->photo1->size_variants->getOriginal(), C2paState::INVALID);
		$this->store($this->photo1b->size_variants->getOriginal(), C2paState::NONE);
		$this->store($this->photo2->size_variants->getOriginal(), C2paState::TRUSTED);
		resolve(SaveC2paVerdict::class)->do($this->photo3->size_variants->getOriginal()->id, C2paVerdict::failed(C2paFailure::TIMEOUT), is_upload_check: true, is_file_modified: false);

		$flags = $this->verdicts()->photosWithManifest([$this->photo1->id, $this->photo1b->id, $this->photo3->id, $this->photo4->id]);

		self::assertSame([$this->photo1->id], array_keys($flags), 'only the photos asked for, with a manifest');
		self::assertSame([], $this->verdicts()->photosWithManifest([]));
	}

	private function verdicts(): C2paVerdictOfPhoto
	{
		return resolve(C2paVerdictOfPhoto::class);
	}

	private function raw(): SizeVariant
	{
		return $this->photo1->size_variants->create(SizeVariantType::RAW, 'raw/c2pa-test.dng', new ImageDimension(10, 10), 100);
	}

	private function store(SizeVariant $variant, C2paState $state): void
	{
		resolve(SaveC2paVerdict::class)->do($variant->id, new C2paVerdict($state), is_upload_check: true, is_file_modified: false);
	}
}
