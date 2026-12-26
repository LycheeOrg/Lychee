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
use App\Enum\StorageDiskType;
use App\Events\PhotoSaved;
use App\Events\PhotoVersionChanged;
use App\Image\Watermarker;
use App\Jobs\WatermarkerJob;
use App\Models\Configs;
use App\Models\JobHistory;
use App\Models\Photo;
use App\Models\SizeVariant;
use App\Models\User;
use App\Repositories\ConfigManager;
use Illuminate\Bus\UniqueLock;
use Illuminate\Cache\DatabaseStore;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\AbstractTestCase;

class WatermarkerJobTest extends AbstractTestCase
{
	use DatabaseTransactions;

	/** A copy at a random path, and the next one. */
	private const OLD_COPY = 'original/9f/8e/76543210fedcba9876543210_wmk.jpeg';
	private const NEW_COPY = 'original/1a/2b/0011223344556677889900aa_wmk.jpeg';
	/** A short path the naming strategy derives `original/ab/cd/0123456789abcdef0123456789ab_wmk.jpeg` from. */
	private const SHORT_PATH = 'original/ab/cd/0123456789abcdef0123456789ab.jpg';

	private function makeJob(SizeVariant $variant, int $owner_id, Watermarker $watermarker): WatermarkerJob
	{
		return new class($variant, $owner_id, $watermarker) extends WatermarkerJob {
			public function __construct(
				SizeVariant $variant,
				int $owner_id,
				private Watermarker $watermarker,
			) {
				parent::__construct($variant, $owner_id);
			}

			protected function getWatermarker(): Watermarker
			{
				return $this->watermarker;
			}
		};
	}

	public function testUniqueIdIncludesVariantId(): void
	{
		$user = User::factory()->create();
		$photo = Photo::factory()->owned_by($user)->create();
		$variant = SizeVariant::where('photo_id', $photo->id)->first();

		$job = $this->makeJob($variant, $user->id, $this->mockWatermarker());

		self::assertEquals('watermark:' . $variant->id, $job->uniqueId());
	}

	public function testSkipsWhenAlreadyWatermarked(): void
	{
		$user = User::factory()->create();
		$photo = Photo::factory()->owned_by($user)->create();
		$variant = SizeVariant::where('photo_id', $photo->id)->first();
		$variant->short_path_watermarked = 'watermarked/foo.jpg';
		$variant->save();

		$watermarker = $this->mockWatermarker();
		$watermarker->shouldNotReceive('do');

		$job = $this->makeJob($variant, $user->id, $watermarker);
		$job->handle();

		$history = JobHistory::query()->where('owner_id', '=', $user->id)->latest()->first();
		self::assertEquals(JobStatus::SUCCESS, $history->status);
	}

	public function testMarksSuccessWhenWatermarkApplied(): void
	{
		$user = User::factory()->create();
		$photo = Photo::factory()->owned_by($user)->create();
		$variant = SizeVariant::where('photo_id', $photo->id)->first();

		$watermarker = $this->mockWatermarker();
		$watermarker->shouldReceive('do')->once()->with(\Mockery::on(function (SizeVariant $v) use ($variant): bool {
			// The watermarker is expected to actually apply the mark; we simulate
			// that side effect here since the mock replaces the real implementation.
			SizeVariant::where('id', $variant->id)->update(['short_path_watermarked' => 'watermarked/foo.jpg']);

			return $v->id === $variant->id;
		}))->andReturn(true);

		$job = $this->makeJob($variant, $user->id, $watermarker);
		$job->handle();

		$history = JobHistory::query()->where('owner_id', '=', $user->id)->latest()->first();
		self::assertEquals(JobStatus::SUCCESS, $history->status);
	}

	public function testMarksFailureWhenWatermarkNotApplied(): void
	{
		$user = User::factory()->create();
		$photo = Photo::factory()->owned_by($user)->create();
		$variant = SizeVariant::where('photo_id', $photo->id)->first();

		$watermarker = $this->mockWatermarker();
		// Simulates a no-op watermarker: `do()` is called but leaves the variant unwatermarked.
		$watermarker->shouldReceive('do')->once()->andReturn(false);

		$job = $this->makeJob($variant, $user->id, $watermarker);
		$job->handle();

		$history = JobHistory::query()->where('owner_id', '=', $user->id)->latest()->first();
		self::assertEquals(JobStatus::FAILURE, $history->status);
	}

	public function testFailedMarksHistoryAndLogs(): void
	{
		$user = User::factory()->create();
		$photo = Photo::factory()->owned_by($user)->create();
		$variant = SizeVariant::where('photo_id', $photo->id)->first();

		// Feature 140 (FR-140-15): failed() dispatches these; a real PhotoSaved would log on the `jobs` channel.
		Event::fake([PhotoSaved::class, PhotoVersionChanged::class]);
		Log::shouldReceive('channel')->once()->with('jobs')->andReturnSelf();
		Log::shouldReceive('error')->once();

		$job = $this->makeJob($variant, $user->id, $this->mockWatermarker());
		$job->failed(new \Exception('boom'));

		$history = JobHistory::query()->where('owner_id', '=', $user->id)->latest()->first();
		self::assertEquals(JobStatus::FAILURE, $history->status);
	}

	public function testFailedReleasesJobWhenExceptionCodeIs999(): void
	{
		$user = User::factory()->create();
		$photo = Photo::factory()->owned_by($user)->create();
		$variant = SizeVariant::where('photo_id', $photo->id)->first();

		// Feature 140 (FR-140-15): failed() dispatches these; a real PhotoSaved would log on the `jobs` channel.
		Event::fake([PhotoSaved::class, PhotoVersionChanged::class]);
		Log::shouldReceive('channel')->never();

		$job = $this->makeJob($variant, $user->id, $this->mockWatermarker());
		// No underlying queue `$job` is bound, so `release()` is a safe no-op.
		$job->failed(new \Exception('retry me', 999));

		$history = JobHistory::query()->where('owner_id', '=', $user->id)->latest()->first();
		self::assertEquals(JobStatus::FAILURE, $history->status);
	}

	public function testGetWatermarkerResolvesFromContainer(): void
	{
		// With watermarking disabled, the real `Watermarker::do()` returns
		// immediately without touching any image file, so it is safe to use
		// the real (non-overridden) `WatermarkerJob::getWatermarker()` here.
		\App\Models\Configs::set('watermark_enabled', '0');

		$user = User::factory()->create();
		$photo = Photo::factory()->owned_by($user)->create();
		$variant = SizeVariant::where('photo_id', $photo->id)->first();

		$job = new WatermarkerJob($variant, $user->id);
		$job->handle();

		$history = JobHistory::query()->where('owner_id', '=', $user->id)->latest()->first();
		self::assertEquals(JobStatus::FAILURE, $history->status);
	}

	/** S-140-29: on an asynchronous queue the uniqueness lock lives in the database (Feature 140, FR-140-15). */
	public function testUniqueLockLivesInTheDatabaseOnAsynchronousQueues(): void
	{
		[$user, $variant] = $this->sizeOfNewPhoto();
		Config::set('queue.default', 'database');

		self::assertInstanceOf(DatabaseStore::class, new WatermarkerJob($variant, $user->id)->uniqueVia()->getStore());
	}

	/** S-140-29: on `sync` it lives in the default store. */
	public function testUniqueLockLivesInTheDefaultStoreOnSync(): void
	{
		[$user, $variant] = $this->sizeOfNewPhoto();
		Config::set('queue.default', 'sync');

		self::assertSame(Cache::store(), new WatermarkerJob($variant, $user->id)->uniqueVia());
	}

	/** S-140-26: a dispatch while the job waits is dropped and writes no row; the job writes one. */
	public function testADispatchWhileTheJobIsQueuedIsDroppedAndWritesNoRow(): void
	{
		[$user, $variant] = $this->sizeOfNewPhoto();
		$this->bindWatermarker(fn (): bool => true);
		Queue::fake();

		WatermarkerJob::dispatch($variant, $user->id);
		WatermarkerJob::dispatch($variant, $user->id);

		Queue::assertPushed(WatermarkerJob::class, 1);
		self::assertCount(0, $this->rows($user));

		$this->pushed()->sole()->handle();

		self::assertSame([JobStatus::SUCCESS], $this->statuses($user));
		$this->releaseUniqueLocks();
	}

	/** S-140-30: an exception of the stamp is logged, the row ends as FAILURE, the job is neither released nor failed. */
	public function testAnExceptionOfTheStampIsLoggedAndEndsAsFailure(): void
	{
		[$user, $variant] = $this->sizeOfNewPhoto();
		$this->bindWatermarker(fn (): bool => throw new \RuntimeException('boom'));
		Log::shouldReceive('channel')->once()->with('jobs')->andReturnSelf();
		Log::shouldReceive('error')->once();
		$job = new WatermarkerJob($variant, $user->id)->withFakeQueueInteractions();

		$job->handle();

		$job->assertNotReleased();
		$job->assertNotFailed();
		self::assertSame([JobStatus::FAILURE], $this->statuses($user));
	}

	/**
	 * S-140-28: every attempt and failed() run on their own copy restored
	 * from one payload; an attempt the worker ended leaves the row STARTED.
	 */
	public function testRestoredCopiesContinueTheJobsRow(): void
	{
		[$user, $variant] = $this->sizeOfNewPhoto();
		$this->bindWatermarker(fn (): bool => true);
		$payload = serialize(new WatermarkerJob($variant, $user->id));

		$this->restore($payload)->handle();
		$this->reopen($user);
		$this->restore($payload)->handle();

		self::assertSame([JobStatus::SUCCESS], $this->statuses($user));

		$this->reopen($user);
		Event::fake([PhotoSaved::class, PhotoVersionChanged::class]);
		$this->restore($payload)->failed(new \Exception('worker gave up'));

		self::assertSame([JobStatus::FAILURE], $this->statuses($user));
	}

	/**
	 * S-140-35: a later attempt tells the listings before its stamp, also
	 * when that stamp fails; the first attempt does not.
	 *
	 * @param bool $stamp_throws whether the mocked `do()` throws
	 */
	#[DataProvider('stampOutcomeProvider')]
	public function testALaterAttemptTellsTheListingsBeforeItsStamp(bool $stamp_throws): void
	{
		[$user, $variant] = $this->sizeOfNewPhoto();
		Event::fake([PhotoSaved::class, PhotoVersionChanged::class]);
		$seen = [];
		$this->bindWatermarker(function () use (&$seen, $stamp_throws): bool {
			$seen[] = [Event::dispatched(PhotoSaved::class)->count(), Event::dispatched(PhotoVersionChanged::class)->count()];

			return $stamp_throws ? throw new \RuntimeException('boom') : true;
		});
		$payload = serialize(new WatermarkerJob($variant, $user->id));

		$this->restore($payload)->handle();
		$this->reopen($user);
		$job = $this->restore($payload)->withFakeQueueInteractions();
		$job->job->attempts = 2;
		$job->handle();

		self::assertSame([[0, 0], [1, 1]], $seen);
		Event::assertDispatched(PhotoSaved::class, fn (PhotoSaved $event): bool => $event->photo_ids === [$variant->photo_id]);
		Event::assertDispatched(PhotoVersionChanged::class, fn (PhotoVersionChanged $event): bool => $event->photo_ids === [$variant->photo_id]);
	}

	/**
	 * @return array<string,array{bool}>
	 */
	public static function stampOutcomeProvider(): array
	{
		return ['stamp saved' => [false], 'stamp threw' => [true]];
	}

	/**
	 * S-140-35: failed() tells the listings too, also for exception code 999.
	 */
	#[DataProvider('exceptionCodeProvider')]
	public function testFailedTellsTheListings(int $code): void
	{
		[$user, $variant] = $this->sizeOfNewPhoto();
		Event::fake([PhotoSaved::class, PhotoVersionChanged::class]);

		new WatermarkerJob($variant, $user->id)->withFakeQueueInteractions()->failed(new \Exception('worker gave up', $code));

		Event::assertDispatchedTimes(PhotoSaved::class, 1);
		Event::assertDispatchedTimes(PhotoVersionChanged::class, 1);
		self::assertSame([JobStatus::FAILURE], $this->statuses($user));
	}

	/**
	 * @return array<string,array{int}>
	 */
	public static function exceptionCodeProvider(): array
	{
		return ['any code' => [0], 'code 999' => [999]];
	}

	/** S-140-34: two jobs of one owner for two sizes sharing a short path keep their own rows. */
	public function testJobsOfSizesSharingAShortPathKeepTheirOwnRows(): void
	{
		$user = User::factory()->create();
		$first = SizeVariant::query()->where('photo_id', '=', Photo::factory()->owned_by($user)->create()->id)->firstOrFail();
		$second = SizeVariant::query()->where('photo_id', '=', Photo::factory()->owned_by($user)->create()->id)->firstOrFail();
		$second->short_path = $first->short_path;
		$second->save();
		$this->bindWatermarker(fn (SizeVariant $v): bool => $v->id === $first->id ? throw new \RuntimeException('boom') : true);
		$first_job = new WatermarkerJob($first, $user->id);
		$second_job = new WatermarkerJob($second, $user->id);

		$first_job->handle();
		$second_job->handle();

		self::assertEqualsCanonicalizing([JobStatus::FAILURE, JobStatus::SUCCESS], $this->statuses($user));

		$this->reopen($user);
		Event::fake([PhotoSaved::class, PhotoVersionChanged::class]);
		$first_job->failed(new \Exception('worker gave up'));

		self::assertEqualsCanonicalizing([JobStatus::FAILURE, JobStatus::STARTED], $this->statuses($user));
	}

	/**
	 * S-140-27: the photo's file lock is held: no stamp, FAILURE, neither
	 * released nor failed, on a worker connection as on `sync`; once the
	 * lock is free the job stamps.
	 */
	#[DataProvider('connectionProvider')]
	public function testABusyPhotoEndsAsFailureWithoutStamping(string $connection): void
	{
		Config::set('queue.default', $connection);
		[$user, $variant] = $this->sizeOfNewPhoto();
		$calls = 0;
		$this->bindWatermarker(function () use (&$calls): bool {
			$calls++;

			return true;
		});
		$this->app->instance(PhotoFileLock::class, new PhotoFileLock(0));
		$lock = Cache::lock(PhotoFileLock::key($variant->photo_id), PhotoFileLock::EXPIRES_SECONDS);
		self::assertTrue($lock->get());
		$job = new WatermarkerJob($variant, $user->id)->withFakeQueueInteractions();

		$job->handle();

		self::assertSame(0, $calls);
		$job->assertNotReleased();
		$job->assertNotFailed();
		self::assertSame([JobStatus::FAILURE], $this->statuses($user));
		self::assertNull($variant->refresh()->short_path_watermarked);

		$lock->release();
		new WatermarkerJob($variant, $user->id)->handle();

		self::assertSame(1, $calls);
	}

	/**
	 * @return array<string,array{string}>
	 */
	public static function connectionProvider(): array
	{
		return ['worker connection' => ['database'], 'sync' => ['sync']];
	}

	/** S-140-27: a size deleted before the job reads it again ends as SKIPPED, its row closed. */
	public function testASizeDeletedBeforeTheJobEndsAsSkipped(): void
	{
		[$user, $variant] = $this->sizeOfNewPhoto();
		$watermarker = $this->mockWatermarker();
		$watermarker->shouldNotReceive('do');
		$this->app->instance(Watermarker::class, $watermarker);
		$job = new WatermarkerJob($variant, $user->id);
		DB::table('size_variants')->where('id', '=', $variant->id)->delete();

		$job->handle();

		self::assertSame([JobStatus::SKIPPED], $this->statuses($user));
	}

	/**
	 * S-140-19: a replace job stamps a watermarked size again, tells the
	 * listings and then deletes the old copy from the size's disk.
	 */
	public function testAReplaceJobStampsAgainAndDeletesTheOldCopy(): void
	{
		[$user, $variant] = $this->watermarkedSize(self::OLD_COPY);
		$this->enableToneChoice();
		Event::fake([PhotoSaved::class, PhotoVersionChanged::class]);
		$watermarker = $this->mockWatermarker();
		$watermarker->shouldReceive('do')->once()->with(\Mockery::on(fn (SizeVariant $v): bool => $v->id === $variant->id))
			->andReturnUsing(fn (SizeVariant $v): bool => $this->saveCopy($v, self::NEW_COPY));
		$this->app->instance(Watermarker::class, $watermarker);

		new WatermarkerJob($variant, $user->id, replace: true)->handle();

		self::assertSame(self::NEW_COPY, $variant->refresh()->short_path_watermarked);
		Event::assertDispatched(PhotoSaved::class, fn (PhotoSaved $event): bool => $event->photo_ids === [$variant->photo_id]);
		Event::assertDispatched(PhotoVersionChanged::class, fn (PhotoVersionChanged $event): bool => $event->photo_ids === [$variant->photo_id]);
		Storage::disk(StorageDiskType::LOCAL->value)->assertMissing(self::OLD_COPY);
		self::assertSame([JobStatus::SUCCESS], $this->statuses($user));
	}

	/** S-140-19: a stamp that fails keeps the old copy, its file and the row; FAILURE. */
	public function testAReplaceStampThatFailsKeepsTheOldCopy(): void
	{
		[$user, $variant] = $this->watermarkedSize(self::OLD_COPY);
		$this->enableToneChoice();
		Event::fake([PhotoSaved::class, PhotoVersionChanged::class]);
		$this->bindWatermarker(fn (): bool => false);

		new WatermarkerJob($variant, $user->id, replace: true)->handle();

		self::assertSame(self::OLD_COPY, $variant->refresh()->short_path_watermarked);
		Storage::disk(StorageDiskType::LOCAL->value)->assertExists(self::OLD_COPY);
		Event::assertNotDispatched(PhotoSaved::class);
		self::assertSame([JobStatus::FAILURE], $this->statuses($user));
	}

	/**
	 * S-140-19, S-140-25: a replace job on a size without a copy ends as
	 * SKIPPED; once a first copy is saved a replace job replaces it.
	 */
	public function testAReplaceJobWaitsForAFirstCopy(): void
	{
		[$user, $variant] = $this->sizeOfNewPhoto();
		Storage::fake(StorageDiskType::LOCAL->value);
		$this->enableToneChoice();
		Event::fake([PhotoSaved::class, PhotoVersionChanged::class]);
		$calls = 0;
		$this->bindWatermarker(function (SizeVariant $v) use (&$calls): bool {
			$calls++;

			return $this->saveCopy($v, self::NEW_COPY);
		});

		new WatermarkerJob($variant, $user->id, replace: true)->handle();

		self::assertSame(0, $calls);
		self::assertSame([JobStatus::SKIPPED], $this->statuses($user));

		$this->saveCopy($variant, self::OLD_COPY);
		Storage::disk(StorageDiskType::LOCAL->value)->put(self::OLD_COPY, 'old');
		new WatermarkerJob($variant, $user->id, replace: true)->handle();

		self::assertSame(1, $calls);
		self::assertSame(self::NEW_COPY, $variant->refresh()->short_path_watermarked);
		Storage::disk(StorageDiskType::LOCAL->value)->assertMissing(self::OLD_COPY);
	}

	/**
	 * S-140-40: the choice turned off after the dispatch: SKIPPED, nothing stamped, the copy kept.
	 */
	#[DataProvider('choiceOffProvider')]
	public function testAReplaceJobIsSkippedOnceTheChoiceIsOff(string $key, string $value): void
	{
		[$user, $variant] = $this->watermarkedSize(self::OLD_COPY);
		$this->enableToneChoice();
		$watermarker = $this->mockWatermarker();
		$watermarker->shouldNotReceive('do');
		$this->app->instance(Watermarker::class, $watermarker);
		$job = new WatermarkerJob($variant, $user->id, replace: true);
		Configs::set($key, $value);

		$job->handle();

		self::assertSame([JobStatus::SKIPPED], $this->statuses($user));
		self::assertSame(self::OLD_COPY, $variant->refresh()->short_path_watermarked);
		Storage::disk(StorageDiskType::LOCAL->value)->assertExists(self::OLD_COPY);
	}

	/**
	 * @return array<string,array{string,string}>
	 */
	public static function choiceOffProvider(): array
	{
		return ['auto colour off' => ['watermark_auto_color', '0'], 'dark id emptied' => ['watermark_photo_id_dark', '']];
	}

	/** S-140-27: a replace job while the photo's file lock is held: no stamp, FAILURE, the copy kept. */
	public function testAReplaceJobOnABusyPhotoKeepsTheCopy(): void
	{
		[$user, $variant] = $this->watermarkedSize(self::OLD_COPY);
		$this->enableToneChoice();
		$watermarker = $this->mockWatermarker();
		$watermarker->shouldNotReceive('do');
		$this->app->instance(Watermarker::class, $watermarker);
		$this->app->instance(PhotoFileLock::class, new PhotoFileLock(0));
		$lock = Cache::lock(PhotoFileLock::key($variant->photo_id), PhotoFileLock::EXPIRES_SECONDS);
		self::assertTrue($lock->get());

		new WatermarkerJob($variant, $user->id, replace: true)->handle();

		self::assertSame([JobStatus::FAILURE], $this->statuses($user));
		self::assertSame(self::OLD_COPY, $variant->refresh()->short_path_watermarked);
		Storage::disk(StorageDiskType::LOCAL->value)->assertExists(self::OLD_COPY);
		$lock->release();
	}

	/**
	 * S-140-22, S-140-37: on `sync` a running replace job no longer holds
	 * its key: a change saved while it stamps pushes a new job, and a
	 * second change while that one waits is dropped.
	 */
	public function testAChangeWhileAReplaceJobRunsIsPushed(): void
	{
		[$user, $variant] = $this->watermarkedSize(self::OLD_COPY);
		$this->enableToneChoice();
		Event::fake([PhotoSaved::class, PhotoVersionChanged::class]);
		$pushed = [];
		$this->bindWatermarker(function (SizeVariant $v) use ($user, &$pushed): bool {
			Queue::fake();
			WatermarkerJob::dispatch($v, $user->id, true);
			$pushed[] = $this->pushed()->count();
			WatermarkerJob::dispatch($v, $user->id, true);
			$pushed[] = $this->pushed()->count();

			return $this->saveCopy($v, self::NEW_COPY);
		});

		WatermarkerJob::dispatch($variant, $user->id, true);

		self::assertSame([1, 1], $pushed);
		$this->releaseUniqueLocks();
	}

	/**
	 * S-140-30: an exception after a successful stamp (a listener of
	 * PhotoSaved): FAILURE, the new copy stays, the old file too.
	 */
	public function testAFailingListenerAfterTheStampKeepsBothFiles(): void
	{
		[$user, $variant] = $this->watermarkedSize(self::OLD_COPY);
		$this->enableToneChoice();
		Event::forget(PhotoSaved::class);
		Event::listen(PhotoSaved::class, fn () => throw new \RuntimeException('listener'));
		$this->bindWatermarker(fn (SizeVariant $v): bool => $this->saveCopy($v, self::NEW_COPY));

		new WatermarkerJob($variant, $user->id, replace: true)->handle();

		self::assertSame([JobStatus::FAILURE], $this->statuses($user));
		self::assertSame(self::NEW_COPY, $variant->refresh()->short_path_watermarked);
		Storage::disk(StorageDiskType::LOCAL->value)->assertExists(self::OLD_COPY);
	}

	/** S-140-30: a replace stamp that throws: FAILURE, the old copy kept. */
	public function testAReplaceStampThatThrowsKeepsTheOldCopy(): void
	{
		[$user, $variant] = $this->watermarkedSize(self::OLD_COPY);
		$this->enableToneChoice();
		$this->bindWatermarker(fn (): bool => throw new \RuntimeException('boom'));

		new WatermarkerJob($variant, $user->id, replace: true)->handle();

		self::assertSame([JobStatus::FAILURE], $this->statuses($user));
		self::assertSame(self::OLD_COPY, $variant->refresh()->short_path_watermarked);
		Storage::disk(StorageDiskType::LOCAL->value)->assertExists(self::OLD_COPY);
	}

	/**
	 * S-140-32: the old copy at the path derived from a short path a size of
	 * another photo shares is kept; one at a random path is deleted.
	 */
	#[DataProvider('sharedOldCopyProvider')]
	public function testTheOldCopyOfASharedSize(string $old_copy, bool $kept): void
	{
		[$user, $variant] = $this->watermarkedSize($old_copy);
		$variant->short_path = self::SHORT_PATH;
		$variant->save();
		$other = SizeVariant::query()->where('photo_id', '=', Photo::factory()->owned_by($user)->create()->id)->firstOrFail();
		$other->short_path = self::SHORT_PATH;
		$other->save();
		$this->enableToneChoice();
		Event::fake([PhotoSaved::class, PhotoVersionChanged::class]);
		$this->bindWatermarker(fn (SizeVariant $v): bool => $this->saveCopy($v, self::NEW_COPY));

		new WatermarkerJob($variant, $user->id, replace: true)->handle();

		self::assertSame([JobStatus::SUCCESS], $this->statuses($user));
		self::assertSame($kept, Storage::disk(StorageDiskType::LOCAL->value)->exists($old_copy));
	}

	/**
	 * @return array<string,array{string,bool}>
	 */
	public static function sharedOldCopyProvider(): array
	{
		return [
			'derived path' => ['original/ab/cd/0123456789abcdef0123456789ab_wmk.jpeg', true],
			'random path' => [self::OLD_COPY, false],
		];
	}

	/** S-140-32: a delete the disk refuses is one `jobs` warning; the new copy stays, SUCCESS. */
	public function testARefusedDeleteIsOneWarning(): void
	{
		[$user, $variant] = $this->watermarkedSize(self::OLD_COPY);
		$disk = Storage::disk(StorageDiskType::LOCAL->value);
		$refusing = \Mockery::mock($disk::class, [$disk->getDriver(), $disk->getAdapter(), $disk->getConfig()])->makePartial();
		$refusing->shouldReceive('delete')->andReturn(false);
		Storage::set(StorageDiskType::LOCAL->value, $refusing);
		$this->enableToneChoice();
		Event::fake([PhotoSaved::class, PhotoVersionChanged::class]);
		$this->bindWatermarker(fn (SizeVariant $v): bool => $this->saveCopy($v, self::NEW_COPY));
		Log::shouldReceive('channel')->once()->with('jobs')->andReturnSelf();
		Log::shouldReceive('warning')->once();

		new WatermarkerJob($variant, $user->id, replace: true)->handle();

		self::assertSame([JobStatus::SUCCESS], $this->statuses($user));
		self::assertSame(self::NEW_COPY, $variant->refresh()->short_path_watermarked);
	}

	/**
	 * S-140-33: a later attempt of a first-copy job finds the copy its
	 * ended attempt saved: SUCCESS without stamping.
	 */
	public function testALaterAttemptFindsTheCopyItSaved(): void
	{
		[$user, $variant] = $this->watermarkedSize(self::OLD_COPY);
		Event::fake([PhotoSaved::class, PhotoVersionChanged::class]);
		$watermarker = $this->mockWatermarker();
		$watermarker->shouldNotReceive('do');
		$this->app->instance(Watermarker::class, $watermarker);
		$job = new WatermarkerJob($variant, $user->id)->withFakeQueueInteractions();
		$job->job->attempts = 2;

		$job->handle();

		self::assertSame([JobStatus::SUCCESS], $this->statuses($user));
	}

	/**
	 * S-140-36: a queued first-copy job never drops a replace dispatch;
	 * a second replace dispatch while the first waits is dropped.
	 */
	public function testAReplaceDispatchHasItsOwnKey(): void
	{
		[$user, $variant] = $this->sizeOfNewPhoto();
		Queue::fake();

		WatermarkerJob::dispatch($variant, $user->id);
		WatermarkerJob::dispatch($variant, $user->id, true);
		WatermarkerJob::dispatch($variant, $user->id, true);

		self::assertSame(['watermark:' . $variant->id, 'watermark:' . $variant->id . ':replace'], $this->pushed()->map(fn (WatermarkerJob $job): string => $job->uniqueId())->all());
		$this->releaseUniqueLocks();
	}

	/**
	 * A Watermarker mock whose tone choice answers from the configs, as the real one does (FR-140-09).
	 * It does not construct a real Watermarker, whose constructor logs when no watermark photo is set.
	 */
	private function mockWatermarker(): MockInterface
	{
		$watermarker = \Mockery::mock(Watermarker::class);
		$watermarker->shouldReceive('is_tone_choice_enabled')->andReturnUsing(function (): bool {
			$config_manager = resolve(ConfigManager::class);

			return $config_manager->getValueAsBool('watermark_enabled') &&
				$config_manager->getValueAsBool('imagick') &&
				$config_manager->getValueAsBool('watermark_auto_color') &&
				$config_manager->getValueAsString('watermark_photo_id_dark') !== '';
		});

		return $watermarker;
	}

	private function enableToneChoice(): void
	{
		Configs::set('watermark_enabled', '1');
		Configs::set('imagick', '1');
		Configs::set('watermark_auto_color', '1');
		Configs::set('watermark_photo_id_dark', 'aaaaaaaaaaaaaaaaaaaaaaaa');
	}

	/**
	 * A size with a copy at `$old_copy` on a fake images disk.
	 *
	 * @return array{0:User,1:SizeVariant}
	 */
	private function watermarkedSize(string $old_copy): array
	{
		[$user, $variant] = $this->sizeOfNewPhoto();
		Storage::fake(StorageDiskType::LOCAL->value);
		Storage::disk(StorageDiskType::LOCAL->value)->put($old_copy, 'old');
		$this->saveCopy($variant, $old_copy);

		return [$user, $variant];
	}

	/** What `do()` does once the copy is written. */
	private function saveCopy(SizeVariant $variant, string $path): bool
	{
		$variant->short_path_watermarked = $path;
		$variant->save();

		return true;
	}

	/**
	 * A photo of a new owner and its first size variant (paths only, no files).
	 *
	 * @return array{0:User,1:SizeVariant}
	 */
	private function sizeOfNewPhoto(): array
	{
		$user = User::factory()->create();
		$photo = Photo::factory()->owned_by($user)->create();

		return [$user, SizeVariant::query()->where('photo_id', '=', $photo->id)->firstOrFail()];
	}

	/**
	 * The Watermarker the real job resolves, its `do()` replaced by `$do`.
	 *
	 * @param \Closure(SizeVariant): bool $do
	 */
	private function bindWatermarker(\Closure $do): void
	{
		$watermarker = $this->mockWatermarker();
		$watermarker->shouldReceive('do')->andReturnUsing($do);
		$this->app->instance(Watermarker::class, $watermarker);
	}

	private function restore(string $payload): WatermarkerJob
	{
		$job = unserialize($payload);
		self::assertInstanceOf(WatermarkerJob::class, $job);

		return $job;
	}

	/** Sets the owner's rows back to STARTED, as attempts the worker ended leave them. */
	private function reopen(User $user): void
	{
		JobHistory::query()->where('owner_id', '=', $user->id)->update(['status' => JobStatus::STARTED]);
	}

	/**
	 * @return Collection<int,JobHistory>
	 */
	private function rows(User $user): Collection
	{
		return JobHistory::query()->where('owner_id', '=', $user->id)->get();
	}

	/**
	 * @return list<JobStatus>
	 */
	private function statuses(User $user): array
	{
		return $this->rows($user)->map(fn (JobHistory $row): JobStatus => $row->status)->values()->all();
	}

	/**
	 * @return Collection<int,WatermarkerJob>
	 */
	private function pushed(): Collection
	{
		return Queue::pushed(WatermarkerJob::class);
	}

	/** `Queue::fake()` never runs the pushed jobs: their uniqueness locks are released here. */
	private function releaseUniqueLocks(): void
	{
		$this->pushed()->each(fn (WatermarkerJob $job) => new UniqueLock(Cache::store())->release($job));
	}
}
