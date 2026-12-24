<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Console;

use App\Console\Commands\C2paTrustRefresh;
use App\Repositories\ConfigManager;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;
use Symfony\Component\Finder\Exception\DirectoryNotFoundException;

class Kernel extends ConsoleKernel
{
	/**
	 * Define the application's command schedule.
	 *
	 * @throws BindingResolutionException
	 */
	protected function schedule(Schedule $schedule): void
	{
		$schedule->command('lychee:photos_added_notification')->weekly();
		// Feature 138, FR-138-07: signers join and leave the official C2PA trust lists.
		$schedule->command('lychee:c2pa_trust_refresh')->weekly()->when(fn (ConfigManager $config_manager): bool => C2paTrustRefresh::isScheduled($config_manager));
	}

	/**
	 * Register the commands for the application.
	 *
	 * @throws \ReflectionException
	 * @throws \RuntimeException
	 * @throws DirectoryNotFoundException
	 */
	protected function commands(): void
	{
		$this->load(__DIR__ . '/Commands');
		$this->load(__DIR__ . '/Commands/Laravel');
		$this->load(__DIR__ . '/Commands/Legacy');
		$this->load(__DIR__ . '/Commands/UserManagment');
		$this->load(__DIR__ . '/Commands/ImageProcessing');
	}
}
