<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Jobs;

use App\Actions\Photo\PhotoFileLock;
use App\Assets\WatermarkGroupedWithRandomSuffixNamingStrategy;
use App\Enum\JobStatus;
use App\Enum\StorageDiskType;
use App\Events\PhotoSaved;
use App\Events\PhotoVersionChanged;
use App\Image\Watermarker;
use App\Jobs\Traits\HasSharedUniqueLockTrait;
use App\Models\JobHistory;
use App\Models\SizeVariant;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Stamps the watermarked copy of one size variant (Feature 140: the spec's
 * `WatermarkerJob` lifecycle, FR-140-14, FR-140-15).
 */
class WatermarkerJob implements ShouldQueue, ShouldBeUniqueUntilProcessing
{
	use Dispatchable;
	use HasSharedUniqueLockTrait;
	use InteractsWithQueue;
	use Queueable;
	use SerializesModels;

	// Deduplicate jobs for the same size variant for 1 hour
	/** @var int */
	public $uniqueFor = 3600;

	/*
	 * Kept by id, not as a model, as in `UploadSizeVariantToS3Job`: a size
	 * deleted before an attempt must reach the SKIPPED outcome, not fail
	 * before `handle()` with an open row (FR-140-15).
	 */
	protected int $variant_id;
	protected string $photo_id;
	protected int $owner_id;
	/** Text of the job history row with a random id: each attempt and `failed()` find the row again by it. */
	protected string $history_text;

	/**
	 * Define a unique ID for the job to prevent duplicates in the queue.
	 *
	 * This is required by the ShouldBeUnique interface
	 * We use the size variant ID as the unique identifier
	 * This ensures that only one job per size variant is processed at a time
	 * The unique ID is prefixed with 'watermark:' to avoid collisions with other jobs
	 * A replace job has its own key, so a queued first-copy job never drops it (Feature 140, FR-140-15).
	 */
	public function uniqueId(): string
	{
		return 'watermark:' . $this->variant_id . ($this->replace ? ':replace' : '');
	}

	/**
	 * Writes nothing: Laravel builds the job before it checks the uniqueness lock (FR-140-15).
	 *
	 * @param bool $replace stamp a new copy of a size that has one (Feature 140, FR-140-12)
	 */
	public function __construct(SizeVariant $variant, int $owner_id, protected bool $replace = false)
	{
		$this->variant_id = $variant->id;
		$this->photo_id = (string) $variant->photo_id;
		$this->owner_id = $owner_id;
		// The path is shortened so that the 66 other characters (an ellipsis included) fit the 200 of `jobs_history.job`.
		$this->history_text = sprintf('Watermark sizeVariant: %s [%s].', Str::limit($variant->short_path, 134), Str::uuid());
	}

	/**
	 * Lifecycle steps 4 to 7: every exception is caught, logged and recorded
	 * as FAILURE; the job is never released.
	 */
	public function handle(): void
	{
		$history = $this->history();
		$history->save();

		try {
			// An ended attempt may have saved a new copy without step 5c.
			if ($this->attempts() > 1) {
				$this->dispatchCopyReplaced();
			}
			$status = $this->stamp();
		} catch (\Throwable $e) {
			Log::channel('jobs')->error(__LINE__ . ':' . __FILE__ . ' Watermark failed for size variant ' . $this->variant_id, [
				'variant_id' => $this->variant_id,
				'photo_id' => $this->photo_id,
				'exception' => $e,
			]);
			$status = JobStatus::FAILURE;
		}

		$history->status = $status;
		$history->save();
	}

	/**
	 * Lifecycle step 5: (a) and (b) under the photo's file lock (FR-140-14), (c) after it.
	 */
	private function stamp(): JobStatus
	{
		/** @var array{0:SizeVariant,1:string,2:StorageDiskType|null}|null $replaced */
		$replaced = null;
		$status = resolve(PhotoFileLock::class)->hold($this->photo_id, function () use (&$replaced): JobStatus {
			$variant = SizeVariant::query()->find($this->variant_id);
			if ($variant === null) {
				return JobStatus::SKIPPED;
			}

			if ($this->replace) {
				// The choice was turned off, or there is no copy yet: left to the Watermark action (S-140-19, S-140-40).
				if (!resolve(Watermarker::class)->is_tone_choice_enabled() || !$variant->is_watermarked) {
					return JobStatus::SKIPPED;
				}
			} elseif ($variant->is_watermarked) {
				// Already watermarked, nothing to do.
				return JobStatus::SUCCESS;
			}

			$old_path = $variant->short_path_watermarked;
			$old_disk = $variant->storage_disk;
			if (!$this->getWatermarker()->do($variant)) {
				return JobStatus::FAILURE;
			}
			if ($old_path !== null) {
				$replaced = [$variant, $old_path, $old_disk];
			}

			return JobStatus::SUCCESS;
		});

		if ($replaced !== null) {
			$this->dispatchCopyReplaced();
			$this->deleteOldCopy(...$replaced);
		}

		return $status;
	}

	/**
	 * Lifecycle step 5c: the old copy goes, unless it is the copy derived
	 * from a `short_path` another size variant shares (S-140-32). A failed
	 * delete is one warning: no row names the file any more.
	 */
	private function deleteOldCopy(SizeVariant $variant, string $old_path, ?StorageDiskType $old_disk): void
	{
		if ($old_path === new WatermarkGroupedWithRandomSuffixNamingStrategy()->derivedPath($variant) && Watermarker::shares_short_path($variant)) {
			return;
		}

		$disk = ($old_disk ?? StorageDiskType::LOCAL)->value;
		$error = null;
		try {
			$deleted = Storage::disk($disk)->delete($old_path);
		} catch (\Throwable $error) {
			$deleted = false;
		}
		if (!$deleted) {
			Log::channel('jobs')->warning('Watermark: the replaced copy could not be deleted.', [
				'disk' => $disk,
				'path' => $old_path,
				'exception' => $error,
			]);
		}
	}

	public function failed(\Throwable $th): void
	{
		$history = $this->history();
		$history->status = JobStatus::FAILURE;
		$history->save();

		// Lifecycle step 8: the ended attempt may have saved a new copy without step 5c.
		$this->dispatchCopyReplaced();

		if ($th->getCode() === 999) {
			$this->release();
		} else {
			Log::channel('jobs')->error(
				__LINE__ . ':' . __FILE__ . ' Watermark failed for size variant ' . $this->variant_id,
				[
					'variant_id' => $this->variant_id,
					'photo_id' => $this->photo_id,
					'code' => $th->getCode(),
					'exception' => $th,
				]
			);
		}
	}

	/**
	 * The job's STARTED row, found again by its text among the owner's
	 * STARTED rows, else a new one (lifecycle steps 4 and 8).
	 */
	private function history(): JobHistory
	{
		$history = JobHistory::query()
			->where('owner_id', '=', $this->owner_id)
			->where('status', '=', JobStatus::STARTED)
			->where('job', '=', $this->history_text)
			->first() ?? new JobHistory();
		$history->owner_id = $this->owner_id;
		$history->job = $this->history_text;
		$history->status = JobStatus::STARTED;

		return $history;
	}

	/**
	 * Lifecycle step 5c: cached listings drop the URL of a replaced copy.
	 */
	private function dispatchCopyReplaced(): void
	{
		PhotoSaved::dispatch([$this->photo_id]);
		PhotoVersionChanged::dispatch([$this->photo_id]);
	}

	protected function getWatermarker(): Watermarker
	{
		return resolve(Watermarker::class);
	}
}
