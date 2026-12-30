<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Jobs;

use App\Actions\Photo\PhotoFileLock;
use App\Actions\SizeVariant\UnnamedPaths;
use App\Enum\JobStatus;
use App\Enum\StorageDiskType;
use App\Models\JobHistory;
use App\Models\SizeVariant;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class UploadSizeVariantToS3Job implements ShouldQueue
{
	use Dispatchable;
	use InteractsWithQueue;
	use Queueable;
	use SerializesModels;

	/** Seconds before an upload put back by a busy photo is tried again */
	private const int RETRY_DELAY_SECONDS = 60;

	protected JobHistory $history;

	/*
	 * The size variant is kept by id, not as a model: a worker restores a
	 * model before `handle()` and fails when it is gone, while a variant
	 * deleted after the dispatch must reach the skip of `upload()`
	 * (Feature 126, FR-126-15).
	 */
	private int $variant_id;
	private ?string $photo_id;
	private string $short_path;

	public function __construct(
		SizeVariant $variant,
		int $owner_id,
	) {
		$this->variant_id = $variant->id;
		$this->photo_id = $variant->photo_id;
		$this->short_path = $variant->short_path;

		// Set up our new history record.
		$this->history = new JobHistory();
		$this->history->owner_id = $owner_id;
		$this->history->job = Str::limit(sprintf('Upload sizeVariant to S3: %s.', $this->short_path), 200);
		$this->history->status = JobStatus::READY;
		$this->history->save();
	}

	public function handle(UnnamedPaths $unnamed_paths): void
	{
		$this->history->status = JobStatus::STARTED;
		$this->history->save();

		try {
			$this->history->status = $this->withPhotoLock(fn (): JobStatus => $this->upload($unnamed_paths));
		} catch (LockTimeoutException) {
			// Another writer holds the photo's files (Feature 126, FR-126-15): try again later.
			Log::channel('jobs')->notice('Upload to S3 put back: the files of photo ' . $this->photo_id . ' are being changed.');
			$this->history->status = JobStatus::READY;
			$this->release(self::RETRY_DELAY_SECONDS);
		}
		$this->history->save();
	}

	/**
	 * Under the photo's file lock (Feature 126, FR-126-15, ADR-126-04).
	 * A size variant without a photo (a sold variant kept by Feature 112)
	 * has no other writer.
	 *
	 * @param \Closure(): JobStatus $upload
	 *
	 * @throws LockTimeoutException
	 */
	private function withPhotoLock(\Closure $upload): JobStatus
	{
		return $this->photo_id === null ? $upload() : resolve(PhotoFileLock::class)->hold($this->photo_id, $upload);
	}

	/**
	 * Moves the files of the size variant as it is now: a resize or a
	 * rotation may have changed or deleted it since the dispatch.
	 */
	private function upload(UnnamedPaths $unnamed_paths): JobStatus
	{
		// By id: a variant that became an older version since the dispatch still moves (Feature 134).
		$variant = SizeVariant::allVersions()->find($this->variant_id);
		if ($variant === null || $variant->storage_disk === StorageDiskType::S3) {
			return JobStatus::SKIPPED;
		}

		$this->copyToS3($variant->short_path);
		$this->copyToS3($variant->short_path_watermarked);

		$variant->storage_disk = StorageDiskType::S3;
		$variant->save();

		// Feature 136, FR-136-09 (Q-136-07 A): a file job of another row
		// naming the same key may have removed the copy before the save.
		$this->copyAgainIfGone($variant->short_path);
		$this->copyAgainIfGone($variant->short_path_watermarked);
		$this->deleteLocalCopies($unnamed_paths, $variant->short_path, $variant->short_path_watermarked);

		return JobStatus::SUCCESS;
	}

	public function failed(\Throwable $th): void
	{
		$this->history->status = JobStatus::FAILURE;
		$this->history->save();

		if ($th->getCode() === 999) {
			$this->release();
		} else {
			Log::channel('jobs')->error(__LINE__ . ':' . __FILE__ . ' Upload failed for ' . $this->short_path);
			Log::channel('jobs')->error(__LINE__ . ':' . __FILE__ . ' ' . $th->getMessage(), $th->getTrace());
		}
	}

	/**
	 * The local copies go once the row names S3, unless a local row of
	 * another photo still names them (Feature 136, FR-136-09). The move is
	 * done: a failure that throws keeps them and names them in a warning, as
	 * `lychee:ghostbuster` does not look at the local disk while S3 is the
	 * upload disk. A delete returning `false` is not logged (spec N7).
	 */
	private function deleteLocalCopies(UnnamedPaths $unnamed_paths, string $short_path, ?string $short_path_watermarked): void
	{
		$paths = $short_path_watermarked === null ? [$short_path] : [$short_path, $short_path_watermarked];
		try {
			foreach ($unnamed_paths->of(StorageDiskType::LOCAL, $paths) as $path) {
				Storage::disk(StorageDiskType::LOCAL->value)->delete($path);
			}
		} catch (\Throwable $e) {
			Log::channel('jobs')->warning('Upload to S3: the local copies could not be deleted.', ['paths' => $paths, 'exception' => $e]);
		}
	}

	/**
	 * The copy on S3 again, when it is no longer there.
	 */
	private function copyAgainIfGone(?string $path): void
	{
		if ($path !== null && $path !== '' && !Storage::disk(StorageDiskType::S3->value)->exists($path)) {
			$this->copyToS3($path);
		}
	}

	/**
	 * Copy the file from local storage to S3, under the same path.
	 */
	private function copyToS3(?string $path): void
	{
		if ($path === null || $path === '') {
			return;
		}

		$read_stream = Storage::disk(StorageDiskType::LOCAL->value)->readStream($path);
		Storage::disk(StorageDiskType::S3->value)->writeStream($path, $read_stream);
	}
}
