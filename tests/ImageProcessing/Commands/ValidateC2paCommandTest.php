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

use App\Actions\Photo\C2pa\C2paBackfillCandidates;
use App\Actions\Photo\C2pa\SaveC2paVerdict;
use App\Enum\C2paCheckMode;
use App\Enum\C2paFailure;
use App\Enum\C2paState;
use App\Enum\C2paTrustList;
use App\Enum\SizeVariantType;
use App\Jobs\ValidateC2paJob;
use App\Metadata\C2pa\C2paVerdict;
use App\Metadata\C2pa\TrustStore;
use App\Models\Configs;
use App\Models\Photo;
use App\Models\PhotoC2pa;
use App\Models\SizeVariant;
use App\Repositories\ConfigManager;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use function Safe\file_get_contents;
use Tests\Feature_v2\Base\BaseApiWithDataTest;

/**
 * Feature 138, FR-138-18 (S-138-16): the check of stored photos from the
 * command line. The shared fixture photos have no file on disk: the job
 * records them as `missing_file`.
 */
class ValidateC2paCommandTest extends BaseApiWithDataTest
{
	/**
	 * A revision of the trust list other than the current one, 16 hexadecimal
	 * characters as every revision (D9): `trust_revision` is `char(16)`, which
	 * PostgreSQL pads with spaces.
	 */
	private const OLDER_REVISION = '0000000000000000';

	protected function setUp(): void
	{
		parent::setUp();
		$this->configure(['c2pa_enabled' => '1', 'has_c2patool' => '1', 'c2patool_path' => '']);
		Process::fake(['*' => Process::result(output: 'c2patool 0.27.23')]);
	}

	protected function tearDown(): void
	{
		Configs::set('maintenance_processing_limit', 1000);
		$this->configure(['c2pa_enabled' => '1', 'has_c2patool' => '2', 'c2patool_path' => '']);
		config(['queue.default' => 'sync']);
		parent::tearDown();
	}

	/**
	 * With the sync queue the command checks `batches` batches of
	 * `maintenance_processing_limit` photos itself, in id order, no more.
	 */
	public function testWithTheSyncQueueItChecksTheNextBatches(): void
	{
		config(['queue.default' => 'sync']);
		Configs::set('maintenance_processing_limit', 2);
		// D16: one variant per photo, its ORIGINAL (no fixture photo has a RAW), in id order.
		$expected = SizeVariant::query()->where('type', '=', SizeVariantType::ORIGINAL->value)->whereHas('photo')->orderBy('id')->limit(4)->pluck('id')->all();

		$this->artisan('lychee:validate_c2pa', ['batches' => 2])->assertExitCode(0);

		self::assertEqualsCanonicalizing($expected, PhotoC2pa::query()->pluck('size_variant_id')->all());
		self::assertSame(C2paFailure::MISSING_FILE, PhotoC2pa::query()->find($expected[0])?->failure);
	}

	/**
	 * A photo the job leaves unchecked is not taken twice in a run (the
	 * jobs are faked, so none gets a row).
	 */
	public function testWithTheSyncQueueNoPhotoIsTakenTwice(): void
	{
		config(['queue.default' => 'sync']);
		Configs::set('maintenance_processing_limit', 2);
		Bus::fake([ValidateC2paJob::class]);

		$this->artisan('lychee:validate_c2pa', ['batches' => 3])->assertExitCode(0);

		$taken = [];
		Bus::assertDispatchedSync(ValidateC2paJob::class, function (ValidateC2paJob $job) use (&$taken): bool {
			$taken[] = $job->size_variant_id;

			return true;
		});
		self::assertCount(6, $taken);
		self::assertCount(6, array_unique($taken));
	}

	public function testBatchesBelowOneIsAnError(): void
	{
		$this->artisan('lychee:validate_c2pa', ['batches' => 0])->assertExitCode(1);

		self::assertSame(0, PhotoC2pa::query()->count());
	}

	public function testRetryAndRecheckCannotBeCombined(): void
	{
		$this->artisan('lychee:validate_c2pa', ['--retry' => true, '--recheck' => true])->assertExitCode(1);

		self::assertSame(0, PhotoC2pa::query()->count());
	}

	public function testWithoutTheValidatorItSaysSoAndFails(): void
	{
		$this->configure(['has_c2patool' => '0']);

		$this->artisan('lychee:validate_c2pa')
			->expectsOutputToContain('c2patool was not found')
			->assertExitCode(1);

		self::assertSame(0, PhotoC2pa::query()->count());
	}

	/**
	 * With any other driver every unchecked photo is queued once; checked
	 * and trashed photos are not.
	 */
	public function testWithAnotherQueueDriverItQueuesEveryUncheckedPhoto(): void
	{
		foreach (['database', 'redis'] as $driver) {
			config(['queue.default' => $driver]);
			Queue::fake([ValidateC2paJob::class]);
			$this->store($this->photo1, new C2paVerdict(C2paState::NONE));
			DB::table('trashed_photos')->updateOrInsert(['photo_id' => $this->photo2->id], ['trashed_at' => now()]);
			$expected = SizeVariant::query()
				->where('type', '=', SizeVariantType::ORIGINAL->value)
				->whereHas('photo')
				->whereNotIn('photo_id', [$this->photo1->id, $this->photo2->id])
				->pluck('id')
				->all();

			$this->artisan('lychee:validate_c2pa', ['batches' => 1])->assertExitCode(0);

			$queued = Queue::pushed(ValidateC2paJob::class)->map(fn (ValidateC2paJob $job): int => $job->size_variant_id)->all();
			self::assertEqualsCanonicalizing($expected, $queued, $driver);
			self::assertNotContains(self::originalId($this->photo1), $queued);
			self::assertNotContains(self::originalId($this->photo2), $queued);
			self::assertSame(0, PhotoC2pa::query()->whereNotNull('failure')->count(), 'nothing ran in the command');
		}
	}

	/**
	 * `--retry` takes the photos whose file could not be checked, least
	 * recently tried first, and leaves the unchecked ones.
	 */
	public function testRetryWithTheSyncQueueTakesTheLeastRecentlyTriedFailures(): void
	{
		config(['queue.default' => 'sync']);
		Configs::set('maintenance_processing_limit', 1);
		$this->failed($this->photo1, 1);
		$this->failed($this->photo1b, 3);

		$this->artisan('lychee:validate_c2pa', ['batches' => 1, '--retry' => true])->assertExitCode(0);

		self::assertTrue(PhotoC2pa::query()->find(self::originalId($this->photo1b))?->updated_at->isAfter(Carbon::now()->subMinute()), 'the oldest failure was tried');
		self::assertTrue(PhotoC2pa::query()->find(self::originalId($this->photo1))?->updated_at->isBefore(Carbon::now()->subMinute()), 'the other one waits');
		self::assertSame(2, PhotoC2pa::query()->count(), 'unchecked photos are left');
	}

	/**
	 * `--recheck` takes the intact manifests checked with another revision
	 * of the trust list whose file Lychee did not rewrite, and nothing else.
	 */
	public function testRecheckTakesOnlyVerdictsANewListCanChange(): void
	{
		config(['queue.default' => 'database']);
		Queue::fake([ValidateC2paJob::class]);
		$current = new TrustStore()->revision();
		$this->store($this->photo1, new C2paVerdict(C2paState::VALID, trust_revision: self::OLDER_REVISION));
		$this->store($this->photo1b, new C2paVerdict(C2paState::TRUSTED, C2paTrustList::OFFICIAL, trust_revision: null));
		// Left alone: already on the current list; rewritten by Lychee; no manifest; broken manifest; in the trash.
		$this->store($this->photo2, new C2paVerdict(C2paState::VALID, trust_revision: $current));
		$this->store($this->photo3, new C2paVerdict(C2paState::TRUSTED, C2paTrustList::OFFICIAL, trust_revision: self::OLDER_REVISION), is_file_modified: true);
		$this->store($this->photo4, new C2paVerdict(C2paState::NONE, trust_revision: self::OLDER_REVISION));
		$this->store($this->photoUnsorted, new C2paVerdict(C2paState::INVALID, trust_revision: self::OLDER_REVISION));
		$this->store($this->subPhoto1, new C2paVerdict(C2paState::VALID, trust_revision: self::OLDER_REVISION));
		DB::table('trashed_photos')->insert(['photo_id' => $this->subPhoto1->id, 'trashed_at' => now()]);

		$this->artisan('lychee:validate_c2pa', ['--recheck' => true])->assertExitCode(0);

		$queued = Queue::pushed(ValidateC2paJob::class);
		self::assertEqualsCanonicalizing([self::originalId($this->photo1), self::originalId($this->photo1b)], $queued->map(fn (ValidateC2paJob $job): int => $job->size_variant_id)->all());
		self::assertTrue($queued->every(fn (ValidateC2paJob $job): bool => $job->mode === C2paCheckMode::RECHECK));
	}

	/**
	 * A re-check that fails leaves its row, and so its place, as it was:
	 * files that are gone must not hold back the others.
	 */
	public function testRecheckGoesPastFilesItCannotCheck(): void
	{
		config(['queue.default' => 'sync']);
		Configs::set('maintenance_processing_limit', 1);
		$original = $this->photo1b->size_variants->getOriginal();
		foreach ([$this->photo1, $this->photo1b, $this->photo2] as $index => $photo) {
			$this->store($photo, new C2paVerdict(C2paState::VALID, trust_revision: self::OLDER_REVISION));
			DB::table('photo_c2pa')->where('size_variant_id', '=', self::originalId($photo))->update(['updated_at' => Carbon::now()->subDays(9 - $index)]);
		}
		// Only the second one has a file.
		$disk = Storage::fake('images');
		$disk->put($original->short_path, 'bytes');
		Process::fake(fn (PendingProcess $process) => in_array('--version', (array) $process->command, true)
			? Process::result(output: 'c2patool 0.27.23')
			: Process::result(output: file_get_contents(base_path('tests/Samples/c2pa/reports/trusted.json'))));

		$this->artisan('lychee:validate_c2pa', ['batches' => 1, '--recheck' => true])
			->expectsOutputToContain('1 photos could not be checked again.')
			->expectsOutputToContain('Batch 1 of 1: 1 photos checked.')
			->assertExitCode(0);

		self::assertSame(C2paState::TRUSTED, PhotoC2pa::query()->find($original->id)?->state);
		self::assertSame(self::OLDER_REVISION, PhotoC2pa::query()->find(self::originalId($this->photo1))?->trust_revision);
		self::assertSame(self::OLDER_REVISION, PhotoC2pa::query()->find(self::originalId($this->photo2))?->trust_revision);
	}

	/**
	 * Files checked at the same second included; read no further than asked.
	 */
	public function testRecheckBatchesTakeEachFileOnce(): void
	{
		$photos = [$this->photo1, $this->photo1b, $this->photo2, $this->photo3, $this->photo4];
		foreach ($photos as $photo) {
			$this->store($photo, new C2paVerdict(C2paState::VALID, trust_revision: self::OLDER_REVISION));
		}
		$ids = array_map(self::originalId(...), $photos);
		sort($ids);
		DB::table('photo_c2pa')->update(['updated_at' => Carbon::now()->subDay()]);
		DB::table('photo_c2pa')->where('size_variant_id', '=', $ids[4])->update(['updated_at' => Carbon::now()->subDays(2)]);

		$batches = iterator_to_array(resolve(C2paBackfillCandidates::class)->recheckBatches(2));

		self::assertSame([[$ids[4], $ids[0]], [$ids[1], $ids[2]], [$ids[3]]], array_map(fn ($batch) => $batch->all(), $batches));

		DB::enableQueryLog();
		DB::flushQueryLog();
		resolve(C2paBackfillCandidates::class)->recheckBatches(2)->current();
		self::assertCount(1, DB::getQueryLog());
		DB::disableQueryLog();
	}

	public function testReportsWhatIsLeft(): void
	{
		config(['queue.default' => 'database']);
		Queue::fake([ValidateC2paJob::class]);
		$total = Photo::query()->count();
		$this->failed($this->photo1, 1);

		$this->artisan('lychee:validate_c2pa')
			->expectsOutputToContain(sprintf('%d photos queued.', $total - 1))
			->expectsOutputToContain(sprintf('Left: %d not checked, 1 that could not be checked, 0 to check again.', $total - 1))
			->assertExitCode(0);
	}

	/**
	 * A failure row tried `$days_ago` days ago.
	 */
	private function failed(Photo $photo, int $days_ago): void
	{
		$this->store($photo, C2paVerdict::failed(C2paFailure::MISSING_FILE));
		DB::table('photo_c2pa')->where('size_variant_id', '=', self::originalId($photo))->update(['updated_at' => Carbon::now()->subDays($days_ago)]);
	}

	private static function originalId(Photo $photo): int
	{
		return $photo->size_variants->getOriginal()->id;
	}

	private function store(Photo $photo, C2paVerdict $verdict, bool $is_file_modified = false): void
	{
		resolve(SaveC2paVerdict::class)->do(self::originalId($photo), $verdict, is_upload_check: true, is_file_modified: $is_file_modified);
	}

	/**
	 * @param array<string,string> $values
	 */
	private function configure(array $values): void
	{
		foreach ($values as $key => $value) {
			Configs::set($key, $value);
		}
		resolve(ConfigManager::class)->invalidateCache();
	}
}
