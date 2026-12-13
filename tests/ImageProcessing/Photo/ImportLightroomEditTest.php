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

use App\Actions\Photo\Create;
use App\Actions\Photo\XmpData\SaveLightroomEdit;
use App\DTO\ImportMode;
use App\Enum\UserUploadTrustLevel;
use App\Events\PhotoSaved;
use App\Exceptions\PhotoSkippedException;
use App\Image\Files\NativeLocalFile;
use App\Models\Configs;
use App\Models\Photo;
use App\Models\PhotoLightroomEdit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\Constants\TestConstants;
use Tests\Feature_v2\Base\BaseApiWithDataTest;
use Tests\Traits\RequireSE;

/**
 * Feature 131, FR-131-02, FR-131-15, FR-131-16: the Lightroom develop
 * settings are stored at import, always (S-131-01, 02, 10, 11, 21, 22).
 */
class ImportLightroomEditTest extends BaseApiWithDataTest
{
	use RequireSE;

	public function tearDown(): void
	{
		Configs::set('lightroom_enabled', true);
		$this->resetSe();
		parent::tearDown();
	}

	public function testStoresTheDevelopSettings(): void
	{
		$this->requireSe();
		$photo = $this->uploadSample(TestConstants::SAMPLE_FILE_XMP_LABEL);

		$edit = PhotoLightroomEdit::query()->find($photo->id);
		self::assertNotNull($edit);
		self::assertIsArray($edit->settings);
		self::assertSame('-0.61', $edit->settings['Exposure2012']);
		self::assertSame('11.0', $edit->settings['ProcessVersion']);
	}

	public function testStoresAnEmptyRowWhenTheFileHasNoEdit(): void
	{
		$photo = $this->uploadSample(TestConstants::SAMPLE_FILE_XMP_REJECTED);

		$edit = PhotoLightroomEdit::query()->find($photo->id);
		self::assertNotNull($edit, 'a checked photo always gets a row (D2)');
		self::assertNull($edit->settings);
	}

	/**
	 * G1, D8: the edit is kept without Supporter Edition and with the switch off.
	 */
	public function testStoresOnEveryEditionAndWithTheSwitchOff(): void
	{
		$this->resetSe();
		Configs::set('lightroom_enabled', false);

		$photo = $this->uploadSample(TestConstants::SAMPLE_FILE_XMP_LABEL);

		self::assertSame('-0.61', PhotoLightroomEdit::query()->find($photo->id)?->settings['Exposure2012']);
	}

	/**
	 * D6: a duplicate that resyncs its metadata gets the edit of the file again.
	 */
	public function testResyncReplacesTheStoredEdit(): void
	{
		$this->actingAs($this->userMayUpload1);
		$photo = $this->create(new ImportMode())->add($this->copyOf(TestConstants::SAMPLE_FILE_XMP_LABEL), $this->album1);
		PhotoLightroomEdit::query()->whereKey($photo->id)->update(['settings' => json_encode(['Exposure2012' => '+9.00'])]);

		// Unchanged EXIF fields: the duplicate is reported as skipped, not resynced.
		$this->catchFailureSilence = [PhotoSkippedException::class];
		try {
			$this->create(new ImportMode(skip_duplicates: true, resync_metadata: true))->add($this->copyOf(TestConstants::SAMPLE_FILE_XMP_LABEL), $this->album1);
			self::fail('A duplicate is reported by an exception.');
		} catch (PhotoSkippedException) {
			// expected
		}

		self::assertSame('-0.61', PhotoLightroomEdit::query()->find($photo->id)?->settings['Exposure2012']);
	}

	/**
	 * A resync that gives a photo its first edit refreshes the cached photo
	 * tiers (`has_lightroom_edits`, FR-131-18), even when it stops before the
	 * album link because the duplicate is skipped.
	 */
	public function testResyncThatAddsAnEditRefreshesTheCachedTiers(): void
	{
		$this->actingAs($this->userMayUpload1);
		$photo = $this->create(new ImportMode())->add($this->copyOf(TestConstants::SAMPLE_FILE_XMP_LABEL), $this->album1);
		PhotoLightroomEdit::query()->whereKey($photo->id)->update(['settings' => null]);
		Event::fake([PhotoSaved::class]);

		$this->catchFailureSilence = [PhotoSkippedException::class];
		try {
			$this->create(new ImportMode(skip_duplicates: true, resync_metadata: true))->add($this->copyOf(TestConstants::SAMPLE_FILE_XMP_LABEL), $this->album1);
		} catch (PhotoSkippedException) {
			// expected
		}

		Event::assertDispatched(PhotoSaved::class, fn (PhotoSaved $event) => $event->photo_ids === [$photo->id]);
	}

	/**
	 * A resync that leaves the photo with an edit as before announces nothing.
	 */
	public function testResyncKeepingTheEditAnnouncesNothing(): void
	{
		$this->actingAs($this->userMayUpload1);
		$this->create(new ImportMode())->add($this->copyOf(TestConstants::SAMPLE_FILE_XMP_LABEL), $this->album1);
		Event::fake([PhotoSaved::class]);

		$this->catchFailureSilence = [PhotoSkippedException::class];
		try {
			$this->create(new ImportMode(skip_duplicates: true, resync_metadata: true))->add($this->copyOf(TestConstants::SAMPLE_FILE_XMP_LABEL), $this->album1);
		} catch (PhotoSkippedException) {
			// expected
		}

		Event::assertNotDispatched(PhotoSaved::class);
	}

	/**
	 * NFR-131-01: a failure while storing the edit never costs the photo.
	 */
	public function testAFailureKeepsThePhoto(): void
	{
		$this->mock(SaveLightroomEdit::class, fn ($mock) => $mock->shouldReceive('do')->andThrow(new \RuntimeException('disk full')));

		$photo = $this->uploadSample(TestConstants::SAMPLE_FILE_XMP_LABEL);

		self::assertNull(PhotoLightroomEdit::query()->find($photo->id));
	}

	public function testDeletingThePhotoDeletesItsEdit(): void
	{
		$photo = $this->uploadSample(TestConstants::SAMPLE_FILE_XMP_LABEL);
		self::assertNotNull(PhotoLightroomEdit::query()->find($photo->id));

		DB::table('photo_album')->where('photo_id', '=', $photo->id)->delete();
		DB::table('statistics')->where('photo_id', '=', $photo->id)->delete();
		DB::table('size_variants')->where('photo_id', '=', $photo->id)->delete();
		DB::table('photos')->where('id', '=', $photo->id)->delete();

		self::assertNull(PhotoLightroomEdit::query()->find($photo->id));
	}

	private function uploadSample(string $sample): Photo
	{
		$response = $this->actingAs($this->userMayUpload1)->upload('Photo', filename: $sample, album_id: $this->album1->id);
		$this->assertCreated($response);

		return Photo::query()->where('checksum', '=', sha1_file(base_path($sample)))->sole();
	}

	private function create(ImportMode $mode): Create
	{
		return new Create($mode, $this->userMayUpload1->id, UserUploadTrustLevel::TRUSTED);
	}

	/**
	 * A temporary copy, so the import never touches the sample itself.
	 */
	private function copyOf(string $sample): NativeLocalFile
	{
		$path = sys_get_temp_dir() . '/' . uniqid('lychee-xmp-', true) . '.jpg';
		copy(base_path($sample), $path);

		return new NativeLocalFile($path);
	}
}
