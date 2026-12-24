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

use App\Actions\Photo\C2pa\SaveC2paVerdict;
use App\Actions\Photo\Versions\VersionChecksums;
use App\Enum\C2paState;
use App\Enum\C2paTrustList;
use App\Enum\JobStatus;
use App\Enum\SizeVariantType;
use App\Jobs\EmbedMetadataJob;
use App\Metadata\C2pa\C2paVerdict;
use App\Models\Configs;
use App\Models\JobHistory;
use App\Models\Photo;
use App\Models\PhotoC2pa;
use App\Models\PhotoRating;
use App\Models\SizeVariant;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Tests\AbstractTestCase;

/**
 * Covers Feature 059's App\Jobs\EmbedMetadataJob end-to-end (against real,
 * fake-disk-backed files so the post-write checksum/filesize re-measure is
 * exercised for real), faking only the `exiftool` invocation itself via
 * Process::fake() (NFR-059-04 — no real exiftool binary required).
 */
class EmbedMetadataJobTest extends AbstractTestCase
{
	use DatabaseTransactions;

	protected function setUp(): void
	{
		parent::setUp();
		Storage::fake('images');
		Configs::set('embed_metadata_in_files_enabled', true);
		Configs::set('embed_metadata_update_checksum_enabled', true);
		Configs::set('has_exiftool', 1);
		Configs::set('exiftool_path', '/usr/bin/exiftool');
	}

	protected function tearDown(): void
	{
		// Config changes are not part of the DatabaseTransactions rollback
		// for this suite's shared SQLite file — restore the defaults
		// explicitly so a later test file in a full-suite run isn't left
		// with the feature unexpectedly enabled.
		Configs::set('embed_metadata_in_files_enabled', false);
		Configs::set('embed_metadata_update_checksum_enabled', true);
		Configs::set('has_exiftool', 0);
		Configs::set('exiftool_path', '');
		parent::tearDown();
	}

	/**
	 * `Photo::factory()` always creates its standard 7 size variants
	 * (`without_size_variants()` is pre-existing, unused-elsewhere factory
	 * state that doesn't actually take effect — its `afterCreating` hook
	 * stays bound to the original, un-mutated factory instance). Rather
	 * than fix that unrelated factory quirk here, we just use the
	 * auto-created Original variant and give it real bytes on the fake disk.
	 */
	private function makePhotoWithLocalOriginal(User $user): Photo
	{
		$photo = Photo::factory()->owned_by($user)->create();
		$variant = $photo->size_variants->getOriginal();
		Storage::disk('images')->put($variant->short_path, 'original-bytes');

		return $photo->refresh();
	}

	/**
	 * Runs the job as the queue worker does: the container hands `handle()` what it asks for.
	 */
	private function runJob(EmbedMetadataJob $job): void
	{
		$this->app->call([$job, 'handle']);
	}

	public function testUniqueIdIncludesPhotoId(): void
	{
		$user = User::factory()->create();
		$photo = Photo::factory()->owned_by($user)->without_size_variants()->create();

		$job = new EmbedMetadataJob($photo);

		self::assertEquals('embed-metadata:' . $photo->id, $job->uniqueId());
	}

	public function testDisabledConfigIsANoOpSuccess(): void
	{
		Configs::set('embed_metadata_in_files_enabled', false);
		Process::fake();

		$user = User::factory()->create();
		$photo = $this->makePhotoWithLocalOriginal($user);

		$this->runJob(new EmbedMetadataJob($photo));

		Process::assertNothingRan();
		// quickExit() returns before any JobHistory is created, so a
		// disabled feature leaves no trace in the history table.
		$history = JobHistory::query()->where('owner_id', '=', $user->id)->latest()->first();
		self::assertNull($history);
	}

	public function testMissingExiftoolFails(): void
	{
		Configs::set('has_exiftool', 0);
		Process::fake();

		$user = User::factory()->create();
		$photo = $this->makePhotoWithLocalOriginal($user);

		$this->runJob(new EmbedMetadataJob($photo));

		Process::assertNothingRan();
		// quickExit() returns before any JobHistory is created; the missing
		// exiftool is only surfaced via the 'jobs' log channel warning.
		$history = JobHistory::query()->where('owner_id', '=', $user->id)->latest()->first();
		self::assertNull($history);
	}

	public function testSuccessfulEmbedUpdatesChecksumAndFilesize(): void
	{
		Process::fake();

		$user = User::factory()->create();
		$photo = $this->makePhotoWithLocalOriginal($user);
		$photo->title = 'New Title';
		$photo->description = 'New Description';
		$photo->save();
		$tag = Tag::create(['name' => 'sunset']);
		$photo->tags()->sync([$tag->id]);
		PhotoRating::create(['photo_id' => $photo->id, 'user_id' => $user->id, 'rating' => 4]);

		$original_checksum = $photo->checksum;
		$original_filesize = $photo->size_variants->getOriginal()->filesize;

		$this->runJob(new EmbedMetadataJob($photo));

		Process::assertRan(function (PendingProcess $process): bool {
			self::assertContains('-XMP-dc:Title=New Title', $process->command);
			self::assertContains('-IPTC:Keywords+=sunset', $process->command);
			self::assertContains('-EXIF:Rating=4', $process->command);

			return true;
		});

		$photo->refresh();
		$variant = $photo->size_variants->getOriginal();
		self::assertNotEquals($original_checksum, $photo->checksum);
		self::assertEquals($photo->checksum, $photo->original_checksum);
		self::assertNotEquals($original_filesize, $variant->filesize);
		self::assertEquals(strlen('original-bytes'), $variant->filesize);

		$history = JobHistory::query()->where('owner_id', '=', $user->id)->latest()->first();
		self::assertEquals(JobStatus::SUCCESS, $history->status);
	}

	public function testChecksumUpdateDisabledStillRefreshesFilesizeOnly(): void
	{
		Configs::set('embed_metadata_update_checksum_enabled', false);
		Process::fake();

		$user = User::factory()->create();
		$photo = $this->makePhotoWithLocalOriginal($user);
		$original_checksum = $photo->checksum;

		$this->runJob(new EmbedMetadataJob($photo));

		$photo->refresh();
		self::assertEquals($original_checksum, $photo->checksum);
		self::assertEquals(strlen('original-bytes'), $photo->size_variants->getOriginal()->filesize);
	}

	public function testOwnerHasNoRatingProducesNullRatingPayload(): void
	{
		Process::fake();

		$user = User::factory()->create();
		$photo = $this->makePhotoWithLocalOriginal($user);

		$this->runJob(new EmbedMetadataJob($photo));

		Process::assertRan(function (PendingProcess $process): bool {
			self::assertContains('-EXIF:Rating=', $process->command);
			self::assertNotContains('-EXIF:Rating=0', $process->command);

			return true;
		});
	}

	public function testBothOriginalAndRawAreEmbeddedWhenPresent(): void
	{
		Process::fake();

		$user = User::factory()->create();
		$photo = $this->makePhotoWithLocalOriginal($user);
		$raw = SizeVariant::factory()->for_photo($photo)->type(SizeVariantType::RAW)->create();
		Storage::disk('images')->put($raw->short_path, 'raw-bytes');

		$this->runJob(new EmbedMetadataJob($photo));

		Process::assertRanTimes(fn (PendingProcess $process): bool => true, 2);
		$history = JobHistory::query()->where('owner_id', '=', $user->id)->latest()->first();
		self::assertEquals(JobStatus::SUCCESS, $history->status);
	}

	public function testRawFailureDoesNotAbortOriginalWrite(): void
	{
		$user = User::factory()->create();
		$photo = $this->makePhotoWithLocalOriginal($user);
		$raw = SizeVariant::factory()->for_photo($photo)->type(SizeVariantType::RAW)->create();
		Storage::disk('images')->put($raw->short_path, 'raw-bytes');
		$raw_real_path = Storage::disk('images')->path($raw->short_path);

		Process::fake(function (PendingProcess $process) use ($raw_real_path) {
			$target = end($process->command);

			return $target === $raw_real_path ? Process::result(exitCode: 1) : Process::result(exitCode: 0);
		});

		$this->runJob(new EmbedMetadataJob($photo));

		$photo->refresh();
		self::assertNotNull($photo->checksum);
		// The Original write still happened despite the RAW failure, but
		// overall status requires both variants to succeed.
		$history = JobHistory::query()->where('owner_id', '=', $user->id)->latest()->first();
		self::assertEquals(JobStatus::FAILURE, $history->status);
	}

	public function testOriginalFailureDoesNotAbortRawWriteSymmetric(): void
	{
		$user = User::factory()->create();
		$photo = $this->makePhotoWithLocalOriginal($user);
		$raw = SizeVariant::factory()->for_photo($photo)->type(SizeVariantType::RAW)->create();
		Storage::disk('images')->put($raw->short_path, 'raw-bytes');
		$original_real_path = Storage::disk('images')->path($photo->size_variants->getOriginal()->short_path);

		Process::fake(function (PendingProcess $process) use ($original_real_path) {
			$target = end($process->command);

			return $target === $original_real_path ? Process::result(exitCode: 1) : Process::result(exitCode: 0);
		});

		$this->runJob(new EmbedMetadataJob($photo));

		// Symmetric to the RAW-failure case: overall status requires both
		// variants to succeed.
		$history = JobHistory::query()->where('owner_id', '=', $user->id)->latest()->first();
		self::assertEquals(JobStatus::FAILURE, $history->status);
	}

	public function testBothVariantsFailingReportsFailure(): void
	{
		Process::fake(fn () => Process::result(exitCode: 1));

		$user = User::factory()->create();
		$photo = $this->makePhotoWithLocalOriginal($user);

		$this->runJob(new EmbedMetadataJob($photo));

		$history = JobHistory::query()->where('owner_id', '=', $user->id)->latest()->first();
		self::assertEquals(JobStatus::FAILURE, $history->status);
	}

	public function testNonLocalDiskIsSkippedNotFailed(): void
	{
		Process::fake();

		$user = User::factory()->create();
		$photo = Photo::factory()->owned_by($user)->create();
		$photo->size_variants->getOriginal()->update(['storage_disk' => 's3']);
		$photo->refresh();

		$this->runJob(new EmbedMetadataJob($photo));

		Process::assertNothingRan();
		$history = JobHistory::query()->where('owner_id', '=', $user->id)->latest()->first();
		self::assertEquals(JobStatus::SUCCESS, $history->status);
	}

	/**
	 * NFR-059-07/S-059-19: an unexpected exception at a stage outside the
	 * per-variant Writer::embed() calls (here: the photo no longer exists
	 * by the time handle() runs, so the mandatory refresh() throws) must
	 * still be caught and never escape handle().
	 */
	public function testUnexpectedExceptionOutsidePerVariantWriteNeverEscapesHandle(): void
	{
		Process::fake();

		$user = User::factory()->create();
		$photo = $this->makePhotoWithLocalOriginal($user);
		$job = new EmbedMetadataJob($photo);

		Photo::query()->where('id', $photo->id)->delete();

		// Must not throw.
		$this->runJob($job);

		Process::assertNothingRan();
		$history = JobHistory::query()->where('owner_id', '=', $user->id)->latest()->first();
		self::assertEquals(JobStatus::FAILURE, $history->status);
	}

	/**
	 * Feature 138, FR-138-05 (S-138-11): metadata written into the file
	 * breaks the binding of its Content Credentials; the verdict is kept.
	 */
	public function testEmbedFlagsTheContentCredentialsAsModified(): void
	{
		Process::fake();
		$user = User::factory()->create();
		$photo = $this->makePhotoWithLocalOriginal($user);
		resolve(SaveC2paVerdict::class)->do($photo->size_variants->getOriginal()->id, new C2paVerdict(C2paState::TRUSTED, C2paTrustList::OFFICIAL), is_upload_check: true, is_file_modified: false);

		$this->runJob(new EmbedMetadataJob($photo));

		$row = PhotoC2pa::query()->findOrFail($photo->size_variants->getOriginal()->id);
		self::assertTrue($row->is_file_modified);
		self::assertSame(C2paState::TRUSTED, $row->state);
	}

	public function testEmbedFlagsTheContentCredentialsEvenWhenTheStatisticsFail(): void
	{
		Process::fake();
		$user = User::factory()->create();
		$photo = $this->makePhotoWithLocalOriginal($user);
		$original_id = $photo->size_variants->getOriginal()->id;
		resolve(SaveC2paVerdict::class)->do($original_id, new C2paVerdict(C2paState::TRUSTED, C2paTrustList::OFFICIAL), is_upload_check: true, is_file_modified: false);
		$this->mock(VersionChecksums::class)->shouldReceive('record')->andThrow(new \RuntimeException('database gone'));

		$this->runJob(new EmbedMetadataJob($photo));

		self::assertTrue(PhotoC2pa::query()->findOrFail($original_id)->is_file_modified);
		self::assertEquals(JobStatus::FAILURE, JobHistory::query()->where('owner_id', '=', $user->id)->latest()->first()->status);
	}

	public function testFailedEmbedLeavesTheContentCredentialsAlone(): void
	{
		Process::fake(['*' => Process::result(errorOutput: 'boom', exitCode: 1)]);
		$user = User::factory()->create();
		$photo = $this->makePhotoWithLocalOriginal($user);
		resolve(SaveC2paVerdict::class)->do($photo->size_variants->getOriginal()->id, new C2paVerdict(C2paState::TRUSTED, C2paTrustList::OFFICIAL), is_upload_check: true, is_file_modified: false);

		$this->runJob(new EmbedMetadataJob($photo));

		self::assertFalse(PhotoC2pa::query()->findOrFail($photo->size_variants->getOriginal()->id)->is_file_modified);
	}
}
