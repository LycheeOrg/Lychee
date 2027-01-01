<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2027 LycheeOrg.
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

use App\Actions\Photo\LiveVideo;
use App\Actions\Photo\PhotoFileLock;
use App\Actions\SizeVariant\UnnamedPaths;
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
use Psr\Log\LoggerInterface;
use Tests\AbstractTestCase;

class UploadSizeVariantToS3JobTest extends AbstractTestCase
{
	use DatabaseTransactions;

	/** Feature 137, FR-137-07, S-137-06: the live video is uploaded as the size variant it is. */
	public function testUploadsTheLiveVideoAsItsOwnVariant(): void
	{
		Storage::fake(StorageDiskType::LOCAL->value);
		Storage::fake(StorageDiskType::S3->value);

		$user = User::factory()->create();
		$photo = Photo::factory()->owned_by($user)->create();
		$live = resolve(LiveVideo::class)->attach($photo, 'live/foo.mov', StorageDiskType::LOCAL, 9, str_repeat('a', 40));
		Storage::disk(StorageDiskType::LOCAL->value)->put('live/foo.mov', 'live-data');

		new UploadSizeVariantToS3Job($live, $user->id)->handle(new UnnamedPaths());

		Storage::disk(StorageDiskType::S3->value)->assertExists('live/foo.mov');
		Storage::disk(StorageDiskType::LOCAL->value)->assertMissing('live/foo.mov');
		self::assertEquals(StorageDiskType::S3, $live->refresh()->storage_disk);
		self::assertEquals(StorageDiskType::LOCAL, SizeVariant::where('photo_id', $photo->id)->where('type', '=', SizeVariantType::ORIGINAL)->first()->storage_disk);

		$history = JobHistory::query()->where('owner_id', '=', $user->id)->latest()->first();
		self::assertEquals(JobStatus::SUCCESS, $history->status);
	}

	/** Feature 137, FR-137-07: uploading the original no longer drags the live video along. */
	public function testUploadsTheOriginalWithoutTouchingTheLiveVideo(): void
	{
		Storage::fake(StorageDiskType::LOCAL->value);
		Storage::fake(StorageDiskType::S3->value);

		$user = User::factory()->create();
		$photo = Photo::factory()->owned_by($user)->create();
		resolve(LiveVideo::class)->attach($photo, 'live/foo.mov', StorageDiskType::LOCAL, 9, str_repeat('a', 40));
		Storage::disk(StorageDiskType::LOCAL->value)->put('live/foo.mov', 'live-data');

		$variant = SizeVariant::where('photo_id', $photo->id)->where('type', '=', SizeVariantType::ORIGINAL)->first();
		Storage::disk(StorageDiskType::LOCAL->value)->put($variant->short_path, 'variant-data');

		new UploadSizeVariantToS3Job($variant, $user->id)->handle(new UnnamedPaths());

		Storage::disk(StorageDiskType::S3->value)->assertExists($variant->short_path);
		Storage::disk(StorageDiskType::LOCAL->value)->assertMissing($variant->short_path);
		Storage::disk(StorageDiskType::S3->value)->assertMissing('live/foo.mov');
		Storage::disk(StorageDiskType::LOCAL->value)->assertExists('live/foo.mov');
		self::assertEquals(StorageDiskType::S3, $variant->refresh()->storage_disk);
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

		new UploadSizeVariantToS3Job($variant, $user->id)->handle(new UnnamedPaths());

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

		new UploadSizeVariantToS3Job($variant, $user->id)->handle(new UnnamedPaths());

		Storage::disk(StorageDiskType::S3->value)->assertExists($variant->short_path_watermarked);
		Storage::disk(StorageDiskType::LOCAL->value)->assertMissing($variant->short_path_watermarked);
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
			new UploadSizeVariantToS3Job($variant, $user->id)->handle(new UnnamedPaths());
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

		$job->handle(new UnnamedPaths());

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
		$job->handle(new UnnamedPaths());

		Storage::disk(StorageDiskType::S3->value)->assertMissing($variant->short_path);
		$history = JobHistory::query()->where('owner_id', '=', $user->id)->latest()->first();
		self::assertEquals(JobStatus::SKIPPED, $history->status);
	}

	/**
	 * Feature 136, S-136-19 (FR-136-09): the local file stays while a local
	 * row of another photo still names it, as older Lychee versions made
	 * them; the move of that row then deletes it.
	 */
	public function testKeepsTheLocalFileWhileALocalRowOfAnotherPhotoNamesIt(): void
	{
		Storage::fake(StorageDiskType::LOCAL->value);
		Storage::fake(StorageDiskType::S3->value);

		$user = User::factory()->create();
		$first = SizeVariant::where('photo_id', Photo::factory()->owned_by($user)->create()->id)->where('type', '=', SizeVariantType::THUMB)->first();
		$second = SizeVariant::where('photo_id', Photo::factory()->owned_by($user)->create()->id)->where('type', '=', SizeVariantType::THUMB)->first();
		$second->short_path = $first->short_path;
		$second->save();
		Storage::disk(StorageDiskType::LOCAL->value)->put($first->short_path, 'variant-data');

		new UploadSizeVariantToS3Job($first, $user->id)->handle(new UnnamedPaths());

		Storage::disk(StorageDiskType::S3->value)->assertExists($first->short_path);
		Storage::disk(StorageDiskType::LOCAL->value)->assertExists($first->short_path);
		self::assertEquals(StorageDiskType::S3, $first->refresh()->storage_disk);

		new UploadSizeVariantToS3Job($second, $user->id)->handle(new UnnamedPaths());

		Storage::disk(StorageDiskType::LOCAL->value)->assertMissing($first->short_path);
		self::assertEquals(StorageDiskType::S3, $second->refresh()->storage_disk);
	}

	/**
	 * Feature 136, S-136-21 (FR-136-09, Q-136-07 A): the S3 copy disappears
	 * after the copy and before the row is saved (a file job of another row
	 * naming the key). After its save the job copies it again from the local
	 * file, then deletes the local copy.
	 */
	public function testCopiesAgainAnS3CopyRemovedBeforeTheRowIsSaved(): void
	{
		Storage::fake(StorageDiskType::LOCAL->value);
		Storage::fake(StorageDiskType::S3->value);
		$user = User::factory()->create();
		$variant = SizeVariant::where('photo_id', Photo::factory()->owned_by($user)->create()->id)->where('type', '=', SizeVariantType::THUMB)->first();
		Storage::disk(StorageDiskType::LOCAL->value)->put($variant->short_path, 'variant-data');
		$removed = false;
		SizeVariant::saving(function (SizeVariant $saved) use (&$removed, $variant): void {
			if (!$removed && $saved->id === $variant->id) {
				$removed = true;
				Storage::disk(StorageDiskType::S3->value)->delete($variant->short_path);
			}
		});

		new UploadSizeVariantToS3Job($variant, $user->id)->handle(new UnnamedPaths());

		self::assertTrue($removed);
		Storage::disk(StorageDiskType::S3->value)->assertExists($variant->short_path);
		Storage::disk(StorageDiskType::LOCAL->value)->assertMissing($variant->short_path);
		self::assertEquals(StorageDiskType::S3, $variant->refresh()->storage_disk);
	}

	/**
	 * Feature 136, S-136-22 (FR-136-09): the local cleanup fails after the
	 * row names S3. The move stays a success, the local files stay, and a
	 * jobs warning names them.
	 */
	public function testAFailedLocalCleanupIsLoggedAndTheMoveSucceeds(): void
	{
		Storage::fake(StorageDiskType::LOCAL->value);
		Storage::fake(StorageDiskType::S3->value);
		$user = User::factory()->create();
		$variant = SizeVariant::where('photo_id', Photo::factory()->owned_by($user)->create()->id)->where('type', '=', SizeVariantType::THUMB)->first();
		Storage::disk(StorageDiskType::LOCAL->value)->put($variant->short_path, 'variant-data');
		$failing_lookup = new class() extends UnnamedPaths {
			public function of(StorageDiskType $disk, array $paths): array
			{
				throw new \RuntimeException('lookup failed');
			}
		};
		$channel = \Mockery::spy(LoggerInterface::class);
		Log::shouldReceive('channel')->with('jobs')->andReturn($channel);

		new UploadSizeVariantToS3Job($variant, $user->id)->handle($failing_lookup);

		self::assertEquals(StorageDiskType::S3, $variant->refresh()->storage_disk);
		Storage::disk(StorageDiskType::S3->value)->assertExists($variant->short_path);
		Storage::disk(StorageDiskType::LOCAL->value)->assertExists($variant->short_path);
		$channel->shouldHaveReceived('warning')->once()->withArgs(fn (string $message, array $context): bool => in_array($variant->short_path, $context['paths'] ?? [], true));
		self::assertEquals(JobStatus::SUCCESS, JobHistory::query()->where('owner_id', '=', $user->id)->latest()->first()->status);
	}
}
