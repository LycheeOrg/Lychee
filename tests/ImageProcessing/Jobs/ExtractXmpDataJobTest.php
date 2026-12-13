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

namespace Tests\ImageProcessing\Jobs;

use App\Constants\PhotoAlbum as PA;
use App\Enum\CullStatus;
use App\Enum\XmpReadFailure;
use App\Events\PhotoSaved;
use App\Jobs\ExtractXmpDataJob;
use App\Models\Configs;
use App\Models\Photo;
use App\Models\PhotoLightroomEdit;
use App\Models\PhotoRating;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\Constants\TestConstants;
use Tests\Feature_v2\Base\BaseApiWithDataTest;

/**
 * Feature 131, FR-131-12 (S-131-20): the backfill of one photo, as if it had
 * been imported before Feature 131.
 */
class ExtractXmpDataJobTest extends BaseApiWithDataTest
{
	public function tearDown(): void
	{
		Configs::set('xmp_import_rating', true);
		Configs::set('xmp_import_colour_label', true);
		Configs::set('xmp_backfill_rating', false);
		parent::tearDown();
	}

	public function testStoresTheEditAndLabelsEveryUnlabelledRow(): void
	{
		$photo = $this->importedBefore(TestConstants::SAMPLE_FILE_XMP_LABEL);
		$this->linkTo($photo, $this->subAlbum1->id, 'blue');

		ExtractXmpDataJob::dispatchSync($photo->id);

		self::assertSame('-0.61', PhotoLightroomEdit::query()->find($photo->id)?->settings['Exposure2012']);
		self::assertSame('red', $this->label($photo, $this->album1->id));
		self::assertSame('blue', $this->label($photo, $this->subAlbum1->id), 'a label set by hand is kept');
	}

	public function testRatingOnlyWithTheBackfillSwitch(): void
	{
		$photo = $this->importedBefore(TestConstants::SAMPLE_FILE_XMP_LABEL);

		ExtractXmpDataJob::dispatchSync($photo->id);
		self::assertNull($this->ownerRating($photo));

		PhotoLightroomEdit::query()->whereKey($photo->id)->delete();
		Configs::set('xmp_backfill_rating', true);
		ExtractXmpDataJob::dispatchSync($photo->id);
		self::assertSame(4, $this->ownerRating($photo));
	}

	public function testRejectOnEveryUnflaggedRowWithTheBackfillSwitch(): void
	{
		$photo = $this->importedBefore(TestConstants::SAMPLE_FILE_XMP_REJECTED);
		$this->linkTo($photo, $this->subAlbum1->id, null, CullStatus::PICKED->value);

		ExtractXmpDataJob::dispatchSync($photo->id);
		self::assertSame(CullStatus::UNFLAGGED->value, $this->cull($photo, $this->album1->id));

		Configs::set('xmp_backfill_rating', true);
		ExtractXmpDataJob::dispatchSync($photo->id);
		self::assertSame(CullStatus::REJECTED->value, $this->cull($photo, $this->album1->id));
		self::assertSame(CullStatus::PICKED->value, $this->cull($photo, $this->subAlbum1->id), 'a pick set by hand is kept');
		self::assertSame('purple', $this->label($photo, $this->album1->id));
	}

	/**
	 * Q-131-11 A, S-131-26: a photo whose file is gone is recorded as a failure.
	 */
	public function testAMissingFileIsRecordedAsAFailure(): void
	{
		// Factory photos have size variants without files.
		ExtractXmpDataJob::dispatchSync($this->photo1->id);

		$edit = PhotoLightroomEdit::query()->find($this->photo1->id);
		self::assertNotNull($edit);
		self::assertNull($edit->settings);
		self::assertSame(XmpReadFailure::MISSING_FILE, $edit->failure);
	}

	/**
	 * Q-131-11 A, S-131-26: a file that is there but cannot be read is a
	 * failure too, and nothing is applied from it.
	 */
	public function testAnUnreadableFileIsRecordedAsAFailure(): void
	{
		if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
			self::markTestSkipped('root reads every file whatever its mode.');
		}
		$photo = $this->importedBefore(TestConstants::SAMPLE_FILE_XMP_LABEL);
		Configs::set('xmp_backfill_rating', true);
		$path = $photo->size_variants->getOriginal()->getFile()->toLocalFile()->getRealPath();
		chmod($path, 0000);

		try {
			ExtractXmpDataJob::dispatchSync($photo->id);
		} finally {
			chmod($path, 0644);
		}

		$edit = PhotoLightroomEdit::query()->find($photo->id);
		self::assertSame(XmpReadFailure::UNREADABLE, $edit?->failure);
		self::assertNull($edit->settings);
		self::assertNull($this->ownerRating($photo));
		self::assertNull($this->label($photo, $this->album1->id));
	}

	/**
	 * S-131-26: a retry that reads the file clears the failure.
	 */
	public function testASuccessfulReadClearsTheFailure(): void
	{
		$photo = $this->importedBefore(TestConstants::SAMPLE_FILE_XMP_LABEL);
		PhotoLightroomEdit::query()->create(['photo_id' => $photo->id, 'settings' => null, 'failure' => XmpReadFailure::UNREADABLE]);

		ExtractXmpDataJob::dispatchSync($photo->id);

		$edit = PhotoLightroomEdit::query()->find($photo->id);
		self::assertNull($edit?->failure);
		self::assertSame('-0.61', $edit->settings['Exposure2012']);
	}

	public function testAStoredEditRefreshesTheCachedTiers(): void
	{
		$photo = $this->importedBefore(TestConstants::SAMPLE_FILE_XMP_LABEL);
		Event::fake([PhotoSaved::class]);

		ExtractXmpDataJob::dispatchSync($photo->id);

		Event::assertDispatched(PhotoSaved::class, fn (PhotoSaved $event) => $event->photo_ids === [$photo->id]);
	}

	/**
	 * Uploads the sample into album1 without any XMP mapping and forgets its
	 * edit, as a photo imported before Feature 131.
	 */
	private function importedBefore(string $sample): Photo
	{
		Configs::set('xmp_import_rating', false);
		Configs::set('xmp_import_colour_label', false);
		$response = $this->actingAs($this->userMayUpload1)->upload('Photo', filename: $sample, album_id: $this->album1->id);
		$this->assertCreated($response);
		Configs::set('xmp_import_rating', true);
		Configs::set('xmp_import_colour_label', true);

		$photo = Photo::query()->where('checksum', '=', sha1_file(base_path($sample)))->sole();
		PhotoLightroomEdit::query()->whereKey($photo->id)->delete();

		return $photo;
	}

	private function linkTo(Photo $photo, string $album_id, ?string $label, int $cull = 0): void
	{
		DB::table(PA::PHOTO_ALBUM)->insert(['photo_id' => $photo->id, 'album_id' => $album_id, 'colour_label' => $label, 'cull_status' => $cull]);
	}

	private function label(Photo $photo, string $album_id): ?string
	{
		return DB::table(PA::PHOTO_ALBUM)->where(PA::PHOTO_ID, '=', $photo->id)->where(PA::ALBUM_ID, '=', $album_id)->value('colour_label');
	}

	private function cull(Photo $photo, string $album_id): int
	{
		return (int) DB::table(PA::PHOTO_ALBUM)->where(PA::PHOTO_ID, '=', $photo->id)->where(PA::ALBUM_ID, '=', $album_id)->value('cull_status');
	}

	private function ownerRating(Photo $photo): ?int
	{
		return PhotoRating::query()->where('photo_id', '=', $photo->id)->where('user_id', '=', $photo->owner_id)->value('rating');
	}
}
