<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Console\Commands;

use App\Metadata\C2pa\TrustListRefresher;
use App\Metadata\C2pa\TrustListRefreshException;
use App\Metadata\C2pa\TrustStore;
use App\Repositories\ConfigManager;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Refreshes the official C2PA trust lists (Feature 138, FR-138-07,
 * CLI-138-02).
 *
 * Lychee ships a snapshot of the lists; signers join them and leave them.
 * The command is scheduled weekly while Content Credentials are validated
 * and the refresh is not turned off; run by hand, it always refreshes.
 */
class C2paTrustRefresh extends Command
{
	/**
	 * The name and signature of the console command.
	 *
	 * @var string
	 */
	protected $signature = 'lychee:c2pa_trust_refresh';

	/**
	 * The console command description.
	 *
	 * @var string
	 */
	protected $description = 'Download the official C2PA trust lists used to validate Content Credentials';

	public function handle(TrustListRefresher $refresher, TrustStore $trust_store): int
	{
		try {
			[$trust_list, $tsa_list] = $refresher->refresh();
		} catch (TrustListRefreshException $e) {
			// TE-138-02.
			Log::warning('C2PA trust lists could not be refreshed', ['url' => $e->source, 'reason' => $e->reason]);
			$this->error('The C2PA trust lists were not refreshed (' . $e->getMessage() . '). The lists in use are unchanged.');

			return self::FAILURE;
		}

		$this->line(sprintf('C2PA trust lists refreshed: %d signing and %d time-stamp certificates, revision %s.', $trust_list, $tsa_list, $trust_store->revision()));
		$this->line('Run `php artisan lychee:validate_c2pa --recheck` to apply them to photos already checked.');

		return self::SUCCESS;
	}

	/**
	 * Whether the weekly run is due at all: Content Credentials are
	 * validated and the refresh is on (FR-138-07).
	 */
	public static function isScheduled(): bool
	{
		try {
			$config_manager = resolve(ConfigManager::class);

			return $config_manager->getValueAsBool('c2pa_enabled') && $config_manager->getValueAsBool('c2pa_trust_refresh_enabled');
		} catch (\Throwable) {
			// Not installed or not migrated yet.
			return false;
		}
	}
}
