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

namespace Tests\Unit\Jobs;

use App\Actions\Photo\PhotoFileLock;
use App\Enum\JobStatus;
use App\Enum\SizeVariantType;
use App\Enum\StorageDiskType;
use App\Jobs\UploadSizeVariantToS3Job;
use App\Models\JobHistory;
use App\Models\Photo;
use App\Models\SizeVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Tests\AbstractTestCase;

class UploadSizeVariantToS3JobTest extends AbstractTestCase
{
	use DatabaseTransactions;

	public function testUploadsOriginalVariantAndItsLivePhotoPartner(): void
	{
		Storage::fake(StorageDiskType::LOCAL->value);
		Storage::fake(StorageDiskType::S3->value);

		$user = User::factory()->create();
		$photo = Photo::factory()->owned_by($user)->create(['live_photo_short_path' => 'live/foo.mov']);
		Storage::disk(StorageDiskType::LOCAL->value)->put('live/foo.mov', 'live-data');

		$variant = SizeVariant::where('photo_id', $photo->id)->where('type', '=', SizeVariantType::ORIGINAL)->first();
		Storage::disk(StorageDiskType::LOCAL->value)->put($variant->short_path, 'variant-data');

		new UploadSizeVariantToS3Job($variant, $user->id)->handle();

		Storage::disk(StorageDiskType::S3->value)->assertExists($variant->short_path);
		Storage::disk(StorageDiskType::LOCAL->value)->assertMissing($variant->short_path);
		Storage::disk(StorageDiskType::S3->value)->assertExists('live/foo.mov');
		Storage::disk(StorageDiskType::LOCAL->value)->assertMissing('live/foo.mov');

		$variant->refresh();
		self::assertEquals(StorageDiskType::S3, $variant->storage_disk);

		$history = JobHistory::query()->where('owner_id', '=', $user->id)->latest()->first();
		self::assertEquals(JobStatus::SUCCESS, $history->status);
	}

	public function testUploadsNonOriginalVariantWithoutTouchingLivePhoto(): void
	{
		Storage::fake(StorageDiskType::LOCAL->value);
		Storage::fake(StorageDiskType::S3->value);

		$user = User::factory()->create();
		$photo = Photo::factory()->owned_by($user)->create(['live_photo_short_path' => 'live/foo.mov']);

		$variant = SizeVariant::where('photo_id', $photo->id)->where('type', '=', SizeVariantType::THUMB)->first();
		Storage::disk(StorageDiskType::LOCAL->value)->put($variant->short_path, 'variant-data');

		new UploadSizeVariantToS3Job($variant, $user->id)->handle();

		Storage::disk(StorageDiskType::S3->value)->assertExists($variant->short_path);
		Storage::disk(StorageDiskType::S3->value)->assertMissing('live/foo.mov');
	}

	public function testSkipsWatermarkedPathWhenAbsent(): void
	{
		Storage::fake(StorageDiskType::LOCAL->value);
		Storage::fake(StorageDiskType::S3->value);

		$user = User::factory()->create();
		$photo = Photo::factory()->owned_by($user)->create();

		$variant = SizeVariant::where('photo_id', $photo->id)->where('type', '=', SizeVariantType::THUMB)->first();
		self::assertNull($variant->short_path_watermarked);
		Storage::disk(StorageDiskType::LOCAL->value)->put($variant->short_path, 'variant-data');

		new UploadSizeVariantToS3Job($variant, $user->id)->handle();

		Storage::disk(StorageDiskType::S3->value)->assertExists($variant->short_path);
	}

	public function testUploadsWatermarkedPathWhenPresent(): void
	{
		Storage::fake(StorageDiskType::LOCAL->value);
		Storage::fake(StorageDiskType::S3->value);

		$user = User::factory()->create();
		$photo = Photo::factory()->owned_by($user)->create();

		$variant = SizeVariant::where('photo_id', $photo->id)->where('type', '=', SizeVariantType::THUMB)->first();
		$variant->short_path_watermarked = 'watermarked/' . $variant->short_path;
		$variant->save();
		Storage::disk(StorageDiskType::LOCAL->value)->put($variant->short_path, 'variant-data');
		Storage::disk(StorageDiskType::LOCAL->value)->put($variant->short_path_watermarked, 'watermarked-data');

		new UploadSizeVariantToS3Job($variant, $user->id)->handle();

		Storage::disk(StorageDiskType::S3->value)->assertExists($variant->short_path_watermarked);
		Storage::disk(StorageDiskType::LOCAL->value)->assertMissing($variant->short_path_watermarked);
	}

	public function testSkipsLivePhotoPartnerWhenAbsent(): void
	{
		Storage::fake(StorageDiskType::LOCAL->value);
		Storage::fake(StorageDiskType::S3->value);

		$user = User::factory()->create();
		$photo = Photo::factory()->owned_by($user)->create(['live_photo_short_path' => null]);

		$variant = SizeVariant::where('photo_id', $photo->id)->where('type', '=', SizeVariantType::ORIGINAL)->first();
		Storage::disk(StorageDiskType::LOCAL->value)->put($variant->short_path, 'variant-data');

		new UploadSizeVariantToS3Job($variant, $user->id)->handle();

		Storage::disk(StorageDiskType::S3->value)->assertExists($variant->short_path);
	}

	/**
	 * Feature 134 (FR-134-08, S-134-69): the live video belongs to the photo,
	 * and its URL is read on the current original's disk. An older version's
	 * original moves alone.
	 */
	public function testAnOlderOriginalLeavesTheLiveVideoWhereItIs(): void
	{
		Storage::fake(StorageDiskType::LOCAL->value);
		Storage::fake(StorageDiskType::S3->value);

		$user = User::factory()->create();
		$photo = Photo::factory()->owned_by($user)->create(['live_photo_short_path' => 'live/foo.mov']);
		Storage::disk(StorageDiskType::LOCAL->value)->put('live/foo.mov', 'live-data');
		$older = SizeVariant::factory()->for_photo($photo)->type(SizeVariantType::ORIGINAL)->version(1)->create();
		Storage::disk(StorageDiskType::LOCAL->value)->put($older->short_path, 'older-data');

		new UploadSizeVariantToS3Job($older, $user->id)->handle();

		Storage::disk(StorageDiskType::S3->value)->assertExists($older->short_path);
		Storage::disk(StorageDiskType::LOCAL->value)->assertMissing($older->short_path);
		self::assertEquals(StorageDiskType::S3, SizeVariant::allVersions()->findOrFail($older->id)->storage_disk);
		Storage::disk(StorageDiskType::LOCAL->value)->assertExists('live/foo.mov');
		Storage::disk(StorageDiskType::S3->value)->assertMissing('live/foo.mov');
		$history = JobHistory::query()->where('owner_id', '=', $user->id)->latest()->first();
		self::assertEquals(JobStatus::SUCCESS, $history->status);
	}

	/**
	 * Feature 134 (FR-134-08, S-134-69): a new version of a live photo on S3
	 * uploads a current original whose live video moved with the previous one.
	 */
	public function testALiveVideoAlreadyMovedIsLeftAlone(): void
	{
		Storage::fake(StorageDiskType::LOCAL->value);
		Storage::fake(StorageDiskType::S3->value);

		$user = User::factory()->create();
		$photo = Photo::factory()->owned_by($user)->create(['live_photo_short_path' => 'live/foo.mov']);
		Storage::disk(StorageDiskType::S3->value)->put('live/foo.mov', 'live-data');
		$variant = SizeVariant::where('photo_id', $photo->id)->where('type', '=', SizeVariantType::ORIGINAL)->first();
		Storage::disk(StorageDiskType::LOCAL->value)->put($variant->short_path, 'variant-data');

		new UploadSizeVariantToS3Job($variant, $user->id)->handle();

		Storage::disk(StorageDiskType::S3->value)->assertExists($variant->short_path);
		self::assertSame('live-data', Storage::disk(StorageDiskType::S3->value)->get('live/foo.mov'));
		$history = JobHistory::query()->where('owner_id', '=', $user->id)->latest()->first();
		self::assertEquals(JobStatus::SUCCESS, $history->status);
	}

	public function testFailedMarksHistoryAndLogs(): void
	{
		$user = User::factory()->create();
		$photo = Photo::factory()->owned_by($user)->create();
		$variant = SizeVariant::where('photo_id', $photo->id)->first();

		Log::shouldReceive('channel')->twice()->with('jobs')->andReturnSelf();
		Log::shouldReceive('error')->twice();

		$job = new UploadSizeVariantToS3Job($variant, $user->id);
		$job->failed(new \Exception('boom'));

		$history = JobHistory::query()->where('owner_id', '=', $user->id)->latest()->first();
		self::assertEquals(JobStatus::FAILURE, $history->status);
	}

	public function testFailedReleasesJobWhenExceptionCodeIs999(): void
	{
		$user = User::factory()->create();
		$photo = Photo::factory()->owned_by($user)->create();
		$variant = SizeVariant::where('photo_id', $photo->id)->first();

		Log::shouldReceive('channel')->never();

		$job = new UploadSizeVariantToS3Job($variant, $user->id);
		// No underlying queue `$job` is bound, so `release()` is a safe no-op.
		$job->failed(new \Exception('retry me', 999));

		$history = JobHistory::query()->where('owner_id', '=', $user->id)->latest()->first();
		self::assertEquals(JobStatus::FAILURE, $history->status);
	}

	/**
	 * Feature 126 (FR-126-15, S-126-27): the upload waits for the other
	 * writers of the photo's files and goes back to the queue when they hold
	 * them too long.
	 */
	public function testLockedPhotoPutsTheUploadBack(): void
	{
		Storage::fake(StorageDiskType::LOCAL->value);
		Storage::fake(StorageDiskType::S3->value);
		$this->app->instance(PhotoFileLock::class, new PhotoFileLock(wait_seconds: 0));

		$user = User::factory()->create();
		$photo = Photo::factory()->owned_by($user)->create();
		$variant = SizeVariant::where('photo_id', $photo->id)->where('type', '=', SizeVariantType::ORIGINAL)->first();
		Storage::disk(StorageDiskType::LOCAL->value)->put($variant->short_path, 'variant-data');
		$lock = Cache::lock(PhotoFileLock::key($photo->id), PhotoFileLock::EXPIRES_SECONDS);
		self::assertTrue($lock->get());

		try {
			// No underlying queue `$job` is bound, so `release()` is a safe no-op.
			new UploadSizeVariantToS3Job($variant, $user->id)->handle();
		} finally {
			$lock->release();
		}

		Storage::disk(StorageDiskType::LOCAL->value)->assertExists($variant->short_path);
		Storage::disk(StorageDiskType::S3->value)->assertMissing($variant->short_path);
		self::assertEquals(StorageDiskType::LOCAL, $variant->refresh()->storage_disk);
		$history = JobHistory::query()->where('owner_id', '=', $user->id)->latest()->first();
		self::assertEquals(JobStatus::READY, $history->status);
	}

	public function testVariantDeletedMeanwhileUploadsNothing(): void
	{
		Storage::fake(StorageDiskType::LOCAL->value);
		Storage::fake(StorageDiskType::S3->value);

		$user = User::factory()->create();
		$photo = Photo::factory()->owned_by($user)->create();
		$variant = SizeVariant::where('photo_id', $photo->id)->where('type', '=', SizeVariantType::THUMB)->first();
		Storage::disk(StorageDiskType::LOCAL->value)->put($variant->short_path, 'variant-data');
		$job = new UploadSizeVariantToS3Job($variant, $user->id);
		// Pruned by a resize after the dispatch.
		SizeVariant::query()->where('id', '=', $variant->id)->delete();

		$job->handle();

		Storage::disk(StorageDiskType::S3->value)->assertMissing($variant->short_path);
		$history = JobHistory::query()->where('owner_id', '=', $user->id)->latest()->first();
		self::assertEquals(JobStatus::SKIPPED, $history->status);
	}

	/**
	 * Feature 126 (FR-126-15, S-126-29): a queued job is restored by the
	 * worker. A variant pruned while it waited must reach the skip, not fail
	 * the restore.
	 */
	public function testQueuedJobOfAVariantDeletedBeforeItRunsUploadsNothing(): void
	{
		Storage::fake(StorageDiskType::LOCAL->value);
		Storage::fake(StorageDiskType::S3->value);

		$user = User::factory()->create();
		$photo = Photo::factory()->owned_by($user)->create();
		$variant = SizeVariant::where('photo_id', $photo->id)->where('type', '=', SizeVariantType::THUMB)->first();
		Storage::disk(StorageDiskType::LOCAL->value)->put($variant->short_path, 'variant-data');
		$payload = serialize(new UploadSizeVariantToS3Job($variant, $user->id));
		// Pruned by a resize while the job waited in the queue.
		SizeVariant::query()->where('id', '=', $variant->id)->delete();

		/** @var UploadSizeVariantToS3Job $job */
		$job = unserialize($payload);
		$job->handle();

		Storage::disk(StorageDiskType::S3->value)->assertMissing($variant->short_path);
		$history = JobHistory::query()->where('owner_id', '=', $user->id)->latest()->first();
		self::assertEquals(JobStatus::SKIPPED, $history->status);
	}
}
