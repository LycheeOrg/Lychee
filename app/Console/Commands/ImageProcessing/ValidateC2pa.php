<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Console\Commands\ImageProcessing;

use App\Actions\Photo\C2pa\C2paBackfillCandidates;
use App\Enum\C2paCheckMode;
use App\Jobs\ValidateC2paJob;
use App\Metadata\C2pa\C2paValidator;
use App\Repositories\ConfigManager;
use Illuminate\Console\Command;

/**
 * Validates the Content Credentials of stored photos (Feature 138,
 * FR-138-18, CLI-138-01), as the maintenance card does (FR-138-16).
 *
 * With the `sync` queue the command checks the photos itself, `batches`
 * batches of `maintenance_processing_limit`; with any other driver it queues
 * them all for the workers. `--retry` takes the photos whose file could not
 * be checked instead; `--recheck` those whose verdict was taken with another
 * revision of the trust list.
 */
class ValidateC2pa extends Command
{
	/**
	 * The name and signature of the console command.
	 *
	 * @var string
	 */
	protected $signature = 'lychee:validate_c2pa' .
		' {batches=1 : with the sync queue, number of batches of `maintenance_processing_limit` photos to check (ignored otherwise: every photo is queued)}' .
		' {--retry : take the photos whose file could not be checked instead of those not checked yet}' .
		' {--recheck : take the photos checked with another revision of the trust list}';

	/**
	 * The console command description.
	 *
	 * @var string
	 */
	protected $description = 'Validate the Content Credentials (C2PA) of photos imported before Lychee validated them';

	public function handle(C2paBackfillCandidates $candidates, C2paValidator $validator, ConfigManager $config_manager): int
	{
		$batches = (int) $this->argument('batches');
		if ($batches < 1) {
			$this->error('batches must be at least 1.');

			return self::FAILURE;
		}

		$mode = $this->mode();
		if ($mode === null) {
			$this->error('--retry and --recheck cannot be combined.');

			return self::FAILURE;
		}

		if (!$validator->isAvailable()) {
			$this->error('Content Credentials are not validated: c2pa_enabled is off or c2patool was not found.');

			return self::FAILURE;
		}

		$is_sync = config('queue.default', 'sync') === 'sync';
		$batch_size = max(1, $config_manager->getValueAsInt('maintenance_processing_limit'));
		$is_sync ? $this->checkBatches($candidates, $mode, $batches, $batch_size) : $this->queueAll($candidates, $mode);

		$this->line(sprintf(
			'Left: %d not checked, %d that could not be checked, %d to check again.',
			$candidates->unchecked()->count(),
			$candidates->failed()->count(),
			$candidates->recheckable()->count(),
		));

		return self::SUCCESS;
	}

	private function mode(): ?C2paCheckMode
	{
		$retry = $this->option('retry') === true;
		$recheck = $this->option('recheck') === true;

		return match (true) {
			$retry && $recheck => null,
			$retry => C2paCheckMode::FAILED,
			$recheck => C2paCheckMode::RECHECK,
			default => C2paCheckMode::UNCHECKED,
		};
	}

	/**
	 * Checks the photos here, batch after batch, one file each (D16). Their
	 * ids are taken up front, so a file the job leaves as it is is not
	 * taken twice.
	 *
	 * A re-check that fails keeps the verdict and its time, so its file
	 * stays among the first ones: a batch in which no file could be checked
	 * again does not count, or such files would hold back all the others.
	 */
	private function checkBatches(C2paBackfillCandidates $candidates, C2paCheckMode $mode, int $batches, int $batch_size): void
	{
		$is_recheck = $mode === C2paCheckMode::RECHECK;
		$chunks = $candidates->next($mode, $is_recheck ? PHP_INT_MAX : $batches * $batch_size)->chunk($batch_size)->values();
		$total = min($batches, $chunks->count());
		$done = 0;
		foreach ($chunks as $size_variant_ids) {
			$size_variant_ids->each(fn (int $size_variant_id) => ValidateC2paJob::dispatchSync($size_variant_id, $mode));
			if ($is_recheck && $candidates->recheckable()->whereIn('size_variant_id', $size_variant_ids)->count() === $size_variant_ids->count()) {
				$this->line(sprintf('%d photos could not be checked again.', $size_variant_ids->count()));
				continue;
			}

			$done++;
			$this->line(sprintf('Batch %d of %d: %d photos checked.', $done, $total, $size_variant_ids->count()));
			if ($done === $batches) {
				break;
			}
		}

		$this->line($chunks->isEmpty() ? 'No photos to check.' : 'Done.');
	}

	/**
	 * Queues every candidate for the workers.
	 */
	private function queueAll(C2paBackfillCandidates $candidates, C2paCheckMode $mode): void
	{
		$queued = 0;
		foreach ($candidates->all($mode) as $size_variant_id) {
			ValidateC2paJob::dispatch($size_variant_id, $mode);
			$queued++;
		}

		$this->line(sprintf('%d photos queued.', $queued));
	}
}
