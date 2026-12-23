<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Console\Commands\ImageProcessing;

use App\Models\SizeVariant;
use Illuminate\Console\Command;

class VariantFilesize extends Command
{
	/**
	 * The name and signature of the console command.
	 *
	 * @var string
	 */
	protected $signature = 'lychee:variant_filesize {limit=50 : number of photos to process at once (0 means all)}';

	/**
	 * The console command description.
	 *
	 * @var string
	 */
	protected $description = 'Set filesize of size variants if missing';

	/**
	 * Execute the console command.
	 */
	public function handle(): int
	{
		$exit_code = 0;
		$limit = intval($this->argument('limit'));

		if ($this->confirm('This command can take a long time for large instances. Do you really want to run it now ?')) {
			// Every version counts in storage figures (Feature 134, FR-134-12).
			$variants_query = SizeVariant::allVersions()
				->where('filesize', '=', 0)->orderBy('id');

			$count = $variants_query->count();
			if ($count === 0) {
				$this->line('All filesize variants already set in database.');

				return $exit_code;
			}

			// Internally, only holds $limit entries at once
			$variants = $variants_query->limit($limit)->lazyById(100);

			$this->withProgressBar($variants, function (SizeVariant $variant) use (&$exit_code): void {
				$variant_file = $variant->getFile();
				if ($variant_file->exists()) {
					$variant->filesize = $variant_file->getFilesize();
					if (!$variant->save()) {
						$this->line('Failed to update filesize for ' . $variant_file->getRelativePath() . '.');
						$exit_code = -1;
					}
				} else {
					$this->line('No file found at ' . $variant_file->getRelativePath() . '.');
					$exit_code = -1;
				}
			});
		}

		return $exit_code;
	}
}
