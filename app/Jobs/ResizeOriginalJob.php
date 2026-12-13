<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Jobs;

use App\Actions\Photo\ResizeOriginal\ResizeOriginal;
use App\Actions\Photo\ResizeOriginal\ResizeOutcome;
use App\Actions\Photo\ResizeOriginal\ResizeSettings;
use App\Actions\Photo\ResizeOriginal\ResizeSkips;
use App\Enum\JobStatus;
use App\Enum\ResizeStatus;
use App\Enum\SizeVariantType;
use App\Enum\StorageDiskType;
use App\Models\JobHistory;
use App\Models\Photo;
use App\Models\SizeVariant;
use App\Repositories\ConfigManager;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Resizes the original of one photo to the auto-resize limits (Feature 126).
 *
 * Dispatched after an upload (FR-126-01), from the Maintenance page and by
 * `lychee:resize-originals` (FR-126-08, FR-126-09).
 *
 * Under `QUEUE_CONNECTION=sync` it runs inside the upload request, so
 * `handle()` never throws (NFR-126-02), as {@see EmbedMetadataJob}.
 *
 * When the upload deferred the S3 upload of the photo to this job
 * (`$then_upload_to_s3`, ADR-126-01), the job dispatches it once done,
 * whatever the outcome, so no S3 upload races with the resize.
 */
class ResizeOriginalJob implements ShouldQueue, ShouldBeUnique
{
	use Dispatchable;
	use InteractsWithQueue;
	use Queueable;
	use SerializesModels;

	/** @var int Upper bound of the lock, released earlier when the job ends */
	public $uniqueFor = 3600;

	/** @var bool A photo deleted meanwhile has nothing left to resize */
	public $deleteWhenMissingModels = true;

	public function __construct(
		protected Photo $photo,
		public bool $then_upload_to_s3 = false,
	) {
	}

	public function uniqueId(): string
	{
		return 'resize-original:' . $this->photo->id;
	}

	public function handle(): void
	{
		try {
			$this->resize();
		} catch (\Throwable $e) {
			Log::channel('jobs')->error('Resize original job stopped for photo: ' . $this->photo->id, ['exception' => $e]);
		} finally {
			$this->dispatchS3Uploads();
		}
	}

	private function resize(): void
	{
		$settings = ResizeSettings::fromConfig(resolve(ConfigManager::class));
		if (!$settings->isActive()) {
			return;
		}

		$history = new JobHistory();
		$history->owner_id = $this->photo->owner_id;
		$history->job = Str::limit(sprintf('Resize original of photo: %s.', $this->photo->id), 200);
		$history->status = JobStatus::STARTED;
		self::quietly('record its history', fn (): bool => $history->save());

		try {
			$outcome = resolve(ResizeOriginal::class)->do($this->photo, $settings);
			$history->status = self::status($outcome);
			$this->log($outcome);
			$this->recordSkip($outcome);
		} catch (\Throwable $e) {
			// ResizeOriginal does not throw; this guards the sync queue anyway.
			Log::channel('jobs')->error('Resize original job failed for photo: ' . $this->photo->id, ['exception' => $e]);
			$history->status = JobStatus::FAILURE;
		}
		self::quietly('record its history', fn (): bool => $history->save());
	}

	/**
	 * Originals that would come back in every Maintenance batch are recorded,
	 * so the batches leave them out (DO-126-02, ADR-126-02).
	 */
	private function recordSkip(ResizeOutcome $outcome): void
	{
		$reason = ResizeSkips::reasonFor($outcome);
		if ($reason !== null) {
			self::quietly('record the original it could not resize', fn () => ResizeSkips::record($this->photo->id, $reason));
		}
	}

	/**
	 * Records only report: a write that fails must stop neither the resize
	 * nor the S3 hand-over (NFR-126-02).
	 */
	private static function quietly(string $step, \Closure $write): void
	{
		try {
			$write();
		} catch (\Throwable $e) {
			Log::channel('jobs')->warning('Resize original job could not ' . $step . '.', ['exception' => $e]);
		}
	}

	private static function status(ResizeOutcome $outcome): JobStatus
	{
		return match ($outcome->status) {
			ResizeStatus::RESIZED => JobStatus::SUCCESS,
			ResizeStatus::SKIPPED => JobStatus::SKIPPED,
			ResizeStatus::FAILED => JobStatus::FAILURE,
		};
	}

	private function log(ResizeOutcome $outcome): void
	{
		$context = ['photo_id' => $this->photo->id];
		match ($outcome->status) {
			ResizeStatus::RESIZED => Log::channel('jobs')->info('Resized original.', [...$context, 'width' => $outcome->dimension?->width, 'height' => $outcome->dimension?->height]),
			ResizeStatus::SKIPPED => Log::channel('jobs')->info('Original not resized.', [...$context, 'reason' => $outcome->reason?->value]),
			ResizeStatus::FAILED => Log::channel('jobs')->error('Resizing the original failed.', [...$context, 'exception' => $outcome->error]),
		};
	}

	/**
	 * Hands the photo over to the S3 upload that the upload pipeline deferred
	 * to this job: every remaining local variant but the placeholder.
	 */
	private function dispatchS3Uploads(): void
	{
		if (!$this->then_upload_to_s3) {
			return;
		}

		try {
			$this->photo->load('size_variants');
			$this->photo->size_variants->toCollection()
				->filter(fn (?SizeVariant $v): bool => $v !== null && $v->type !== SizeVariantType::PLACEHOLDER && ($v->storage_disk ?? StorageDiskType::LOCAL) === StorageDiskType::LOCAL)
				->each(fn (SizeVariant $v) => UploadSizeVariantToS3Job::dispatch($v, $this->photo->owner_id));
		} catch (\Throwable $e) {
			// The variants stay local; `lychee:s3_migrate` moves them later.
			Log::channel('jobs')->error('Resize original job could not dispatch the S3 uploads of photo: ' . $this->photo->id, ['exception' => $e]);
		}
	}
}
