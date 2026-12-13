<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Console\Commands\ImageProcessing;

use App\Actions\Photo\XmpData\XmpBackfillCandidates;
use App\Jobs\ExtractXmpDataJob;
use App\Repositories\ConfigManager;
use Illuminate\Console\Command;

/**
 * Reads the XMP data of photos imported before it was kept (Feature 132,
 * FR-132-20, CLI-132-01), as the maintenance card does (FR-132-12).
 *
 * With the `sync` queue the command checks the photos itself, `batches`
 * batches of `maintenance_processing_limit` (Q-132-23 A); with any other
 * driver it queues them all for the workers (Q-132-24 A). `--retry` takes
 * the photos whose file could not be read instead (Q-132-25 A).
 */
class ExtractXmpData extends Command
{
	/**
	 * The name and signature of the console command.
	 *
	 * @var string
	 */
	protected $signature = 'lychee:extract_xmp_data' .
		' {batches=1 : with the sync queue, number of batches of `maintenance_processing_limit` photos to check (ignored otherwise: every photo is queued)}' .
		' {--retry : take the photos whose file could not be read instead of those not checked yet}';

	/**
	 * The console command description.
	 *
	 * @var string
	 */
	protected $description = 'Read the XMP data (Lightroom edit, colour label, rating) of photos imported before Lychee kept it';

	public function handle(XmpBackfillCandidates $candidates, ConfigManager $config_manager): int
	{
		$batches = (int) $this->argument('batches');
		if ($batches < 1) {
			$this->error('batches must be at least 1.');

			return self::FAILURE;
		}

		$retry = $this->option('retry') === true;
		$is_sync = config('queue.default', 'sync') === 'sync';
		$batch_size = max(1, $config_manager->getValueAsInt('maintenance_processing_limit'));

		$is_sync ? $this->checkBatches($candidates, $retry, $batches, $batch_size) : $this->queueAll($candidates, $retry);
		$this->line(sprintf('Left: %d not checked, %d that could not be read.', $candidates->unchecked()->count(), $candidates->failed()->count()));

		return self::SUCCESS;
	}

	/**
	 * Checks the photos here, batch after batch. Their ids are taken up
	 * front, so a photo the job leaves unchecked is not taken twice.
	 */
	private function checkBatches(XmpBackfillCandidates $candidates, bool $retry, int $batches, int $batch_size): void
	{
		$chunks = $candidates->next($retry, $batches * $batch_size)->chunk($batch_size)->values();
		foreach ($chunks as $index => $photo_ids) {
			$photo_ids->each(fn (string $photo_id) => ExtractXmpDataJob::dispatchSync($photo_id));
			$this->line(sprintf('Batch %d of %d: %d photos checked.', $index + 1, $chunks->count(), $photo_ids->count()));
		}

		$this->line($chunks->isEmpty() ? 'No photos to check.' : 'Done.');
	}

	/**
	 * Queues every candidate for the workers.
	 */
	private function queueAll(XmpBackfillCandidates $candidates, bool $retry): void
	{
		$queued = 0;
		foreach ($candidates->all($retry) as $photo_id) {
			ExtractXmpDataJob::dispatch($photo_id);
			$queued++;
		}

		$this->line(sprintf('%d photos queued.', $queued));
	}
}
