<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

/**
 * @noinspection PhpDocMissingThrowsInspection
 * @noinspection PhpUnhandledExceptionInspection
 */

namespace Tests\ImageProcessing\Jobs;

use App\Actions\Photo\ResizeOriginal\ResizeSkips;
use App\Enum\JobStatus;
use App\Enum\SizeVariantType;
use App\Enum\StorageDiskType;
use App\Jobs\ResizeOriginalJob;
use App\Jobs\UploadSizeVariantToS3Job;
use App\Models\Configs;
use App\Models\JobHistory;
use App\Models\Photo;
use App\Models\SizeVariant;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Constants\TestConstants;
use Tests\Feature_v2\Base\BaseApiWithDataTest;
use Tests\Traits\RequireSE;
use Tests\Traits\UploadsPhotoModel;

/**
 * Feature 126 (FR-126-02, FR-126-10, NFR-126-02, NFR-126-03; S-126-09, S-126-18, S-126-24, S-126-25):
 * the job records its outcome, never throws, and hands the photo over to
 * the S3 upload once it is done when the upload deferred it.
 */
class ResizeOriginalJobTest extends BaseApiWithDataTest
{
	use RequireSE;
	use UploadsPhotoModel;

	private Photo $photo;

	protected function setUp(): void
	{
		parent::setUp();
		// Before any request: the request scopes the licence it resolves.
		$this->requireSe();
		// Uploaded while the feature is off, so the upload does not resize it.
		$this->photo = $this->uploadPhotoModel(TestConstants::SAMPLE_FILE_NIGHT_IMAGE);
		Config::set('features.v8', true);
		Configs::set('auto_resize_original_enabled', true);
		Configs::set('auto_resize_original_max_long_edge', 1000);
		Configs::set('auto_resize_original_max_short_edge', 0);
	}

	protected function tearDown(): void
	{
		Configs::set('auto_resize_original_enabled', false);
		Configs::set('auto_resize_original_max_long_edge', 3840);
		Configs::set('auto_resize_original_max_short_edge', 2160);
		$this->resetSe();
		parent::tearDown();
	}

	private function history(): ?JobHistory
	{
		return JobHistory::query()->where('job', '=', 'Resize original of photo: ' . $this->photo->id . '.')->latest('id')->first();
	}

	private function recordedReason(): ?string
	{
		/** @var string|null */
		return DB::table(ResizeSkips::TABLE)->where('photo_id', '=', $this->photo->id)->value('reason');
	}

	private function originalWidth(): int
	{
		return $this->photo->fresh('size_variants')->size_variants->getOriginal()->width;
	}

	/**
	 * Local variants the job must hand over to S3: all but the placeholder.
	 */
	private function uploadableVariantCount(): int
	{
		return SizeVariant::query()
			->where('photo_id', '=', $this->photo->id)
			->where('type', '!=', SizeVariantType::PLACEHOLDER->value)
			->count();
	}

	public function testResizesAndRecordsSuccess(): void
	{
		new ResizeOriginalJob($this->photo)->handle();

		self::assertSame(1000, $this->originalWidth());
		self::assertSame(JobStatus::SUCCESS, $this->history()?->status);
		self::assertNull($this->recordedReason());
	}

	public function testSkipIsRecorded(): void
	{
		Configs::set('auto_resize_original_max_long_edge', 10000);

		new ResizeOriginalJob($this->photo)->handle();

		self::assertSame(6720, $this->originalWidth());
		self::assertSame(JobStatus::SKIPPED, $this->history()?->status);
		self::assertNull($this->recordedReason());
	}

	public function testQuickExitWhenTurnedOff(): void
	{
		Configs::set('auto_resize_original_enabled', false);

		new ResizeOriginalJob($this->photo)->handle();

		self::assertSame(6720, $this->originalWidth());
		self::assertNull($this->history());
		self::assertNull($this->recordedReason());
	}

	public function testFailureIsRecordedAndNotThrown(): void
	{
		file_put_contents($this->originalPath($this->photo->size_variants->getOriginal()), 'not an image');

		new ResizeOriginalJob($this->photo)->handle();

		self::assertSame(JobStatus::FAILURE, $this->history()?->status);
		self::assertSame('failed', $this->recordedReason());
	}

	public function testUnreachableDiskIsRecordedAsFailed(): void
	{
		// The original's disk cannot be built: `Storage::disk()` throws.
		Config::set('filesystems.disks.s3', null);
		Storage::forgetDisk(StorageDiskType::S3->value);
		SizeVariant::query()
			->where('photo_id', '=', $this->photo->id)
			->where('type', '=', SizeVariantType::ORIGINAL->value)
			->update(['storage_disk' => StorageDiskType::S3->value]);
		$this->photo->load('size_variants');

		new ResizeOriginalJob($this->photo)->handle();

		self::assertSame(JobStatus::FAILURE, $this->history()?->status);
		self::assertSame('failed', $this->recordedReason());
	}

	public function testHistoryWriteFailureDoesNotStopTheResize(): void
	{
		Bus::fake([UploadSizeVariantToS3Job::class]);
		// Only the rows of this job: the S3 upload jobs write their own.
		JobHistory::saving(fn (JobHistory $history) => str_starts_with($history->job, 'Resize original') ? throw new \RuntimeException('Job history unavailable') : null);

		try {
			new ResizeOriginalJob($this->photo, then_upload_to_s3: true)->handle();
		} finally {
			JobHistory::flushEventListeners();
		}

		self::assertSame(1000, $this->originalWidth());
		self::assertNull($this->history());
		Bus::assertDispatchedTimes(UploadSizeVariantToS3Job::class, $this->uploadableVariantCount());
	}

	public function testUniqueIdIsPerPhoto(): void
	{
		self::assertSame('resize-original:' . $this->photo->id, new ResizeOriginalJob($this->photo)->uniqueId());
	}

	public function testS3UploadsFollowTheResize(): void
	{
		Bus::fake([UploadSizeVariantToS3Job::class]);

		new ResizeOriginalJob($this->photo, then_upload_to_s3: true)->handle();

		// Pruned variants (medium2x, medium, small2x at 1000 px) are not uploaded.
		self::assertSame(1000, $this->originalWidth());
		Bus::assertDispatchedTimes(UploadSizeVariantToS3Job::class, $this->uploadableVariantCount());
	}

	public function testS3UploadsFollowASkipToo(): void
	{
		Configs::set('auto_resize_original_enabled', false);
		Bus::fake([UploadSizeVariantToS3Job::class]);

		new ResizeOriginalJob($this->photo, then_upload_to_s3: true)->handle();

		Bus::assertDispatchedTimes(UploadSizeVariantToS3Job::class, $this->uploadableVariantCount());
	}

	public function testNoS3UploadsWithoutTheFlag(): void
	{
		Bus::fake([UploadSizeVariantToS3Job::class]);

		new ResizeOriginalJob($this->photo)->handle();

		Bus::assertNotDispatched(UploadSizeVariantToS3Job::class);
	}
}
