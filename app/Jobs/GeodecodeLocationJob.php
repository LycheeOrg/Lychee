<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Jobs;

use App\Enum\JobStatus;
use App\Events\PhotoLocationDecoded;
use App\Jobs\Middleware\WaitForRateLimit;
use App\Jobs\Traits\HasFailedTrait;
use App\Metadata\Extractor;
use App\Metadata\Geodecoder;
use App\Models\JobHistory;
use App\Models\Photo;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Asynchronously reverse-geocodes the GPS coordinates of a photo and
 * stores the resolved location string on the photo record.
 */
class GeodecodeLocationJob implements ShouldQueue
{
	use HasFailedTrait;
	use Dispatchable;
	use InteractsWithQueue;
	use Queueable;
	use SerializesModels;

	protected JobHistory $history;
	public string $photo_id;

	/**
	 * Create a new job instance.
	 */
	public function __construct(Photo $photo)
	{
		$this->photo_id = $photo->id;

		$this->history = new JobHistory();
		$this->history->owner_id = $photo->owner_id;
		$this->history->job = Str::limit(sprintf('Geodecode location for %s [%s].', $photo->title, $this->photo_id), 200);
		$this->history->status = JobStatus::READY;

		$this->history->save();
	}

	/**
	 * Get the middleware the job should pass through.
	 *
	 * @return array<int,WaitForRateLimit>
	 */
	public function middleware(): array
	{
		// The public Nominatim server enforces a strict usage policy; a self-hosted
		// instance has no such limit, so jobs can be processed unthrottled.
		if (config('features.v8') === true && config('services.local-geo-decoding.base_url', '') !== '') {
			return [];
		}

		// Wait for the slot rather than release the job: a release counts as an
		// attempt on a worker (a batch fails past --tries) and drops the job on
		// the sync queue.
		return [new WaitForRateLimit('geo-queue')];
	}

	/**
	 * Execute the job.
	 */
	public function handle(): void
	{
		Log::channel('jobs')->info("Starting geodecode location job for photo ID {$this->photo_id}.");
		$this->history->status = JobStatus::STARTED;
		$this->history->save();

		$photo = Photo::findOrFail($this->photo_id);

		if ($photo->latitude === null || $photo->longitude === null) {
			$this->history->status = JobStatus::SUCCESS;
			$this->history->save();

			return;
		}

		$cached_provider = Geodecoder::getGeocoderProvider();
		$location = Geodecoder::decodeLocation_core($photo->latitude, $photo->longitude, $cached_provider);

		if ($location !== null) {
			$location = substr($location, 0, Extractor::MAX_LOCATION_STRING_LENGTH);
		}

		// Feature 131 (FR-131-05): only onto the position just decoded. A photo
		// moved or cleared meanwhile has its own job, or needs no name at all.
		$written = Photo::query()
			->where('id', '=', $this->photo_id)
			->where('latitude', '=', $photo->latitude)
			->where('longitude', '=', $photo->longitude)
			->where(function ($query): void {
				$query->whereNull('location')->orWhere('location', '=', '');
			})
			->update(['location' => $location]);

		// Feature 131 (FR-131-05, Q-131-10): refresh the caches holding the place name.
		PhotoLocationDecoded::dispatchIf($written > 0 && $location !== null, [$this->photo_id]);

		$this->history->status = JobStatus::SUCCESS;
		$this->history->save();
	}
}
