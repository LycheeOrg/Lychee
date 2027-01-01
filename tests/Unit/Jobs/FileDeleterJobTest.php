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

use App\Actions\SizeVariant\UnnamedPaths;
use App\Enum\SizeVariantType;
use App\Enum\StorageDiskType;
use App\Exceptions\MediaFileOperationException;
use App\Jobs\FileDeleterJob;
use App\Models\Photo;
use App\Models\SizeVariant;
use App\Models\User;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\FilesystemAdapter as FlysystemAdapter;
use Mockery;
use Psr\Log\LoggerInterface;
use Tests\AbstractTestCase;

class FileDeleterJobTest extends AbstractTestCase
{
	use DatabaseTransactions;

	public function testDoesNothingForEmptyFileList(): void
	{
		Storage::fake(StorageDiskType::LOCAL->value);

		new FileDeleterJob(StorageDiskType::LOCAL, [])->handle(new UnnamedPaths());
		self::assertTrue(true);
	}

	public function testDeletesExistingLocalFiles(): void
	{
		Storage::fake(StorageDiskType::LOCAL->value);
		Storage::disk(StorageDiskType::LOCAL->value)->put('foo/bar.jpg', 'data');

		new FileDeleterJob(StorageDiskType::LOCAL, ['foo/bar.jpg'])->handle(new UnnamedPaths());

		Storage::disk(StorageDiskType::LOCAL->value)->assertMissing('foo/bar.jpg');
	}

	public function testSilentlyIgnoresMissingLocalFiles(): void
	{
		Storage::fake(StorageDiskType::LOCAL->value);

		new FileDeleterJob(StorageDiskType::LOCAL, ['does/not/exist.jpg'])->handle(new UnnamedPaths());
		self::assertTrue(true);
	}

	public function testThrowsWhenLocalDeletionFails(): void
	{
		Storage::fake(StorageDiskType::LOCAL->value);
		Storage::disk(StorageDiskType::LOCAL->value)->put('foo/bar.jpg', 'data');

		// Removing write permission on the directory makes `unlink()` fail with a warning
		// that Laravel's error handler promotes to a catchable \ErrorException.
		$root = Storage::disk(StorageDiskType::LOCAL->value)->path('foo');
		chmod($root, 0500);

		try {
			$this->assertThrows(
				fn () => new FileDeleterJob(StorageDiskType::LOCAL, ['foo/bar.jpg'])->handle(new UnnamedPaths()),
				MediaFileOperationException::class
			);
		} finally {
			chmod($root, 0700);
		}
	}

	/**
	 * S-112-01: one summary line per job, no line per file (FR-112-01).
	 */
	public function testLogsOneSummaryLinePerJob(): void
	{
		Storage::fake(StorageDiskType::LOCAL->value);
		Storage::disk(StorageDiskType::LOCAL->value)->put('a.jpg', 'data');
		Storage::disk(StorageDiskType::LOCAL->value)->put('b.jpg', 'data');
		Storage::disk(StorageDiskType::LOCAL->value)->put('c.jpg', 'data');

		$channel = \Mockery::spy(LoggerInterface::class);
		Log::shouldReceive('channel')->with('jobs')->andReturn($channel);

		new FileDeleterJob(StorageDiskType::LOCAL, ['a.jpg', 'b.jpg', 'c.jpg'])->handle(new UnnamedPaths());

		Storage::disk(StorageDiskType::LOCAL->value)->assertMissing(['a.jpg', 'b.jpg', 'c.jpg']);
		$channel->shouldHaveReceived('debug')->once();
		$channel->shouldHaveReceived('debug')->with('Processed 3 paths on images.');
	}

	/**
	 * S-112-02: batches of at most 500 paths, none for an empty list (FR-112-03).
	 */
	public function testBatchesSplitsPathsIntoJobsOfAtMost500(): void
	{
		$paths = array_map(fn (int $i): string => 'p/' . $i . '.jpg', range(1, 1201));

		$jobs = FileDeleterJob::batches(StorageDiskType::S3, $paths);

		self::assertCount(3, $jobs);
		self::assertSame([500, 500, 201], array_map(fn (FileDeleterJob $job): int => count($job->file_list), $jobs));
		self::assertSame($paths, array_merge(...array_map(fn (FileDeleterJob $job): array => $job->file_list, $jobs)));
		foreach ($jobs as $job) {
			self::assertSame(StorageDiskType::S3, $job->storage_type);
		}
		self::assertSame([], FileDeleterJob::batches(StorageDiskType::LOCAL, []));
	}

	/**
	 * S-112-19: on a non-local disk, one delete() per path and no exists() (FR-112-02).
	 */
	public function testDeletesOnNonLocalDiskWithoutExistsCheck(): void
	{
		$disk = $this->mockNonLocalDisk();
		$disk->shouldReceive('delete')->with('a.jpg')->once()->andReturn(true);
		$disk->shouldReceive('delete')->with('b.jpg')->once()->andReturn(true);

		new FileDeleterJob(StorageDiskType::S3, ['a.jpg', 'b.jpg'])->handle(new UnnamedPaths());

		$disk->shouldNotHaveReceived('exists');
	}

	/**
	 * S-112-19: a failed delete() on a non-local disk: every path is still tried, then the job throws (FR-112-02).
	 */
	public function testThrowsAfterTryingEveryPathWhenNonLocalDeletionFails(): void
	{
		$disk = $this->mockNonLocalDisk();
		$disk->shouldReceive('delete')->with('a.jpg')->once()->andReturn(false);
		$disk->shouldReceive('delete')->with('b.jpg')->once()->andReturn(true);

		$this->assertThrows(
			fn () => new FileDeleterJob(StorageDiskType::S3, ['a.jpg', 'b.jpg'])->handle(new UnnamedPaths()),
			MediaFileOperationException::class
		);

		$disk->shouldNotHaveReceived('exists');
	}

	/**
	 * Registers a mocked S3 disk whose adapter is not the local one.
	 *
	 * @return FilesystemAdapter&Mockery\MockInterface
	 */
	private function mockNonLocalDisk(): FilesystemAdapter
	{
		$disk = \Mockery::spy(FilesystemAdapter::class);
		$disk->shouldReceive('getAdapter')->andReturn(\Mockery::mock(FlysystemAdapter::class));
		Storage::set(StorageDiskType::S3->value, $disk);

		return $disk;
	}

	/**
	 * Feature 136, S-136-16 (FR-136-09, Q-136-07 A): when it runs, the job
	 * keeps a path a size variant row still names on its disk.
	 */
	public function testKeepsALocalPathARowStillNames(): void
	{
		Storage::fake(StorageDiskType::LOCAL->value);
		$named = $this->variantOfANewPhoto()->short_path;
		Storage::disk(StorageDiskType::LOCAL->value)->put($named, 'data');
		Storage::disk(StorageDiskType::LOCAL->value)->put('free.jpg', 'data');

		new FileDeleterJob(StorageDiskType::LOCAL, [$named, 'free.jpg'])->handle(new UnnamedPaths());

		Storage::disk(StorageDiskType::LOCAL->value)->assertExists($named);
		Storage::disk(StorageDiskType::LOCAL->value)->assertMissing('free.jpg');
	}

	/** Feature 136, S-136-21 (FR-136-09): an S3 key a row names on S3 when the job runs stays. */
	public function testKeepsAnS3PathARowStillNamesOnS3(): void
	{
		Storage::fake(StorageDiskType::S3->value);
		$variant = $this->variantOfANewPhoto();
		$variant->storage_disk = StorageDiskType::S3;
		$variant->save();
		Storage::disk(StorageDiskType::S3->value)->put($variant->short_path, 'data');

		new FileDeleterJob(StorageDiskType::S3, [$variant->short_path])->handle(new UnnamedPaths());

		Storage::disk(StorageDiskType::S3->value)->assertExists($variant->short_path);
	}

	private function variantOfANewPhoto(): SizeVariant
	{
		$photo = Photo::factory()->owned_by(User::factory()->create())->create();

		return SizeVariant::query()->where('photo_id', '=', $photo->id)->where('type', '=', SizeVariantType::ORIGINAL)->firstOrFail();
	}
}
