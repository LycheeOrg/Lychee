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

namespace Tests\ImageProcessing\Commands;

use App\Enum\XmpReadFailure;
use App\Jobs\ExtractXmpDataJob;
use App\Models\Configs;
use App\Models\Photo;
use App\Models\PhotoLightroomEdit;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\Feature_v2\Base\BaseApiWithDataTest;

/**
 * Feature 132, FR-132-20 (S-132-35 … 37, Q-132-23 … 25 A): the backfill from
 * the command line. The shared fixture photos have no file on disk: the job
 * records them as `missing_file`.
 */
class ExtractXmpDataCommandTest extends BaseApiWithDataTest
{
	protected function tearDown(): void
	{
		Configs::set('maintenance_processing_limit', 1000);
		config(['queue.default' => 'sync']);
		parent::tearDown();
	}

	/**
	 * S-132-35: with the sync queue the command checks `batches` batches of
	 * `maintenance_processing_limit` photos itself, in id order, no more.
	 */
	public function testWithTheSyncQueueItChecksTheNextBatches(): void
	{
		config(['queue.default' => 'sync']);
		Configs::set('maintenance_processing_limit', 2);
		$expected = Photo::query()->orderBy('id')->limit(4)->pluck('id')->all();

		$this->artisan('lychee:extract_xmp_data', ['batches' => 2])->assertExitCode(0);

		self::assertEqualsCanonicalizing($expected, PhotoLightroomEdit::query()->pluck('photo_id')->all());
		self::assertSame(XmpReadFailure::MISSING_FILE, PhotoLightroomEdit::query()->find($expected[0])?->failure);
	}

	/**
	 * S-132-35: a photo the job leaves unchecked is not taken twice in a run
	 * (the jobs are faked, so none gets a row).
	 */
	public function testWithTheSyncQueueNoPhotoIsTakenTwice(): void
	{
		config(['queue.default' => 'sync']);
		Configs::set('maintenance_processing_limit', 2);
		Bus::fake([ExtractXmpDataJob::class]);

		$this->artisan('lychee:extract_xmp_data', ['batches' => 3])->assertExitCode(0);

		$taken = [];
		Bus::assertDispatchedSync(ExtractXmpDataJob::class, function (ExtractXmpDataJob $job) use (&$taken): bool {
			$taken[] = $job->photo_id;

			return true;
		});
		self::assertCount(6, $taken);
		self::assertCount(6, array_unique($taken));
	}

	public function testBatchesBelowOneIsAnError(): void
	{
		$this->artisan('lychee:extract_xmp_data', ['batches' => 0])->assertExitCode(1);

		self::assertSame(0, PhotoLightroomEdit::query()->count());
	}

	/**
	 * S-132-36 (Q-132-24 A): with any other driver every unchecked photo is
	 * queued once; checked and trashed photos are not.
	 */
	public function testWithAnotherQueueDriverItQueuesEveryUncheckedPhoto(): void
	{
		foreach (['database', 'redis'] as $driver) {
			config(['queue.default' => $driver]);
			Queue::fake([ExtractXmpDataJob::class]);
			PhotoLightroomEdit::query()->updateOrCreate(['photo_id' => $this->photo1->id], ['settings' => null]);
			DB::table('trashed_photos')->updateOrInsert(['photo_id' => $this->photo2->id], ['trashed_at' => now()]);
			$expected = Photo::query()->whereDoesntHave('lightroom_edit')->pluck('id')->all();

			$this->artisan('lychee:extract_xmp_data', ['batches' => 1])->assertExitCode(0);

			Queue::assertPushed(ExtractXmpDataJob::class, count($expected));
			$queued = Queue::pushed(ExtractXmpDataJob::class)->map(fn (ExtractXmpDataJob $job): string => $job->photo_id)->all();
			self::assertEqualsCanonicalizing($expected, $queued, $driver);
			self::assertNotContains($this->photo1->id, $queued);
			self::assertNotContains($this->photo2->id, $queued);
			self::assertSame(0, PhotoLightroomEdit::query()->whereNotNull('failure')->count(), 'nothing ran in the command');
		}
	}

	/**
	 * S-132-37 (Q-132-25 A): `--retry` takes the photos whose file could not
	 * be read, least recently tried first, and leaves the unchecked ones.
	 */
	public function testRetryWithTheSyncQueueTakesTheLeastRecentlyTriedFailures(): void
	{
		config(['queue.default' => 'sync']);
		Configs::set('maintenance_processing_limit', 1);
		$this->failed($this->photo1, 1);
		$this->failed($this->photo1b, 3);

		$this->artisan('lychee:extract_xmp_data', ['batches' => 1, '--retry' => true])->assertExitCode(0);

		self::assertTrue(PhotoLightroomEdit::query()->find($this->photo1b->id)?->updated_at->isAfter(Carbon::now()->subMinute()), 'the oldest failure was tried');
		self::assertTrue(PhotoLightroomEdit::query()->find($this->photo1->id)?->updated_at->isBefore(Carbon::now()->subMinute()), 'the other one waits');
		self::assertSame(2, PhotoLightroomEdit::query()->count(), 'unchecked photos are left');
	}

	public function testRetryWithAnotherQueueDriverQueuesEveryFailureOutOfTheTrash(): void
	{
		config(['queue.default' => 'database']);
		Queue::fake([ExtractXmpDataJob::class]);
		$this->failed($this->photo1, 1);
		$this->failed($this->photo1b, 2);
		$this->failed($this->photo2, 3);
		DB::table('trashed_photos')->insert(['photo_id' => $this->photo2->id, 'trashed_at' => now()]);

		$this->artisan('lychee:extract_xmp_data', ['--retry' => true])->assertExitCode(0);

		$queued = Queue::pushed(ExtractXmpDataJob::class)->map(fn (ExtractXmpDataJob $job): string => $job->photo_id)->all();
		self::assertEqualsCanonicalizing([$this->photo1->id, $this->photo1b->id], $queued);
	}

	/**
	 * A failure row tried `$days_ago` days ago.
	 */
	private function failed(Photo $photo, int $days_ago): void
	{
		$edit = PhotoLightroomEdit::query()->create(['photo_id' => $photo->id, 'settings' => null, 'failure' => XmpReadFailure::MISSING_FILE]);
		$edit->updated_at = Carbon::now()->subDays($days_ago);
		$edit->save();
	}
}
