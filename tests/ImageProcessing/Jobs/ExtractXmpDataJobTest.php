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

use App\Actions\Photo\Versions\VersionChecksums;
use App\Actions\Photo\WriteRating;
use App\Constants\PhotoAlbum as PA;
use App\Enum\CullStatus;
use App\Enum\XmpReadFailure;
use App\Events\PhotoSaved;
use App\Jobs\ExtractXmpDataJob;
use App\Models\Configs;
use App\Models\Photo;
use App\Models\PhotoLightroomEdit;
use App\Models\PhotoRating;
use Illuminate\Queue\CallQueuedHandler;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\Constants\TestConstants;
use Tests\Feature_v2\Base\BaseApiWithDataTest;

/**
 * Feature 132, FR-132-12 (S-132-20): the backfill of one photo, as if it had
 * been imported before Feature 132.
 */
class ExtractXmpDataJobTest extends BaseApiWithDataTest
{
	protected function tearDown(): void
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

		PhotoLightroomEdit::query()->whereKey($photo->id)->delete();
		Configs::set('xmp_backfill_rating', true);
		ExtractXmpDataJob::dispatchSync($photo->id);
		self::assertSame(CullStatus::REJECTED->value, $this->cull($photo, $this->album1->id));
		self::assertSame(CullStatus::PICKED->value, $this->cull($photo, $this->subAlbum1->id), 'a pick set by hand is kept');
		self::assertSame('purple', $this->label($photo, $this->album1->id));
	}

	/**
	 * Q-132-11 A, S-132-26: a photo whose file is gone is recorded as a failure.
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
	 * Q-132-11 A, S-132-26: a file that is there but cannot be read is a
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
	 * S-132-26: a retry that reads the file clears the failure.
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
	 * php-exif reports a file that fails to read as "no XMP": the job tells
	 * them apart, so the photo stays retryable.
	 */
	public function testAFileThatFailsToReadIsAFailureNotAPhotoWithoutXmp(): void
	{
		$photo = $this->importedBefore(TestConstants::SAMPLE_FILE_XMP_LABEL);
		$path = $photo->size_variants->getOriginal()->getFile()->toLocalFile()->getRealPath();
		$content = file_get_contents($path);
		// A PNG cut short: reading its XMP chunk runs past the end of the file.
		file_put_contents($path, "\x89PNG\r\n\x1a\n\x00\x00\xFF\xFFiTXtXML:com.adobe.xmp");

		try {
			ExtractXmpDataJob::dispatchSync($photo->id);
		} finally {
			file_put_contents($path, $content);
		}

		$edit = PhotoLightroomEdit::query()->find($photo->id);
		self::assertSame(XmpReadFailure::UNREADABLE, $edit?->failure);
		self::assertNull($this->label($photo, $this->album1->id));
	}

	/**
	 * A check completed after the job was queued (an import or a duplicate
	 * resync, which may read a sidecar) is never replaced by the backfill.
	 */
	public function testACompletedCheckIsNeverReplaced(): void
	{
		$photo = $this->importedBefore(TestConstants::SAMPLE_FILE_XMP_LABEL);
		PhotoLightroomEdit::query()->create(['photo_id' => $photo->id, 'settings' => ['Exposure2012' => '+1.50']]);
		Event::fake([PhotoSaved::class]);

		ExtractXmpDataJob::dispatchSync($photo->id);

		$edit = PhotoLightroomEdit::query()->find($photo->id);
		self::assertSame('+1.50', $edit?->settings['Exposure2012']);
		self::assertNull($edit->failure);
		self::assertNull($this->label($photo, $this->album1->id), 'the resync applied the mapping already');
		Event::assertNotDispatched(PhotoSaved::class);
	}

	public function testACompletedCheckIsNeverTurnedIntoAFailure(): void
	{
		PhotoLightroomEdit::query()->create(['photo_id' => $this->photo1->id, 'settings' => null]);

		// Factory photos have size variants without files.
		ExtractXmpDataJob::dispatchSync($this->photo1->id);

		self::assertNull(PhotoLightroomEdit::query()->find($this->photo1->id)?->failure);
	}

	/**
	 * A step of the mapping that fails leaves the photo unchecked, so the
	 * next run applies it; the steps that succeeded stay.
	 */
	public function testAFailedMappingLeavesThePhotoForTheNextRun(): void
	{
		$photo = $this->importedBefore(TestConstants::SAMPLE_FILE_XMP_LABEL);
		Configs::set('xmp_backfill_rating', true);
		$this->mock(WriteRating::class, fn ($mock) => $mock->shouldReceive('fill')->andThrow(new \RuntimeException('deadlock')));

		ExtractXmpDataJob::dispatchSync($photo->id);

		self::assertNull(PhotoLightroomEdit::query()->find($photo->id));
		self::assertSame('red', $this->label($photo, $this->album1->id));
	}

	/**
	 * Each try stamps a failed row, so "Retry failed" moves on to the others.
	 */
	public function testARepeatedFailureStampsTheRow(): void
	{
		$edit = PhotoLightroomEdit::query()->create(['photo_id' => $this->photo1->id, 'settings' => null, 'failure' => XmpReadFailure::MISSING_FILE]);
		$edit->updated_at = Carbon::now()->subDays(2);
		$edit->save();

		ExtractXmpDataJob::dispatchSync($this->photo1->id);

		$edit = PhotoLightroomEdit::query()->find($this->photo1->id);
		self::assertSame(XmpReadFailure::MISSING_FILE, $edit?->failure);
		self::assertTrue($edit->updated_at->isAfter(Carbon::now()->subDay()));
	}

	/**
	 * Laravel calls `failed($exception)` on a job that finally fails, when the
	 * job has such a method: none of the job's own helpers may take that name.
	 */
	public function testAJobThatFinallyFailsIsReportedWithoutASecondError(): void
	{
		resolve(CallQueuedHandler::class)->failed(['command' => serialize(new ExtractXmpDataJob($this->photo1->id))], new \RuntimeException('database gone'), 'uuid');

		self::assertFalse(method_exists(ExtractXmpDataJob::class, 'failed'));
	}

	/**
	 * Uploads the sample into album1 without any XMP mapping and forgets its
	 * edit, as a photo imported before Feature 132.
	 */
	private function importedBefore(string $sample): Photo
	{
		Configs::set('xmp_import_rating', false);
		Configs::set('xmp_import_colour_label', false);
		$response = $this->actingAs($this->userMayUpload1)->upload('Photo', filename: $sample, album_id: $this->album1->id);
		$this->assertCreated($response);
		Configs::set('xmp_import_rating', true);
		Configs::set('xmp_import_colour_label', true);

		$photo = Photo::query()->whereIn('id', resolve(VersionChecksums::class)->photosWith(sha1_file(base_path($sample))))->sole();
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
