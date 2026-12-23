<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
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

namespace Tests\Traits;

use App\Models\Configs;
use App\Repositories\ConfigManager;

/**
 * For the tests that run the real `c2patool` (Feature 138): they are
 * skipped where the tool is not installed, as the ExifTool tests are.
 */
trait RequiresC2patool
{
	protected bool $has_c2patool;
	protected int $has_c2patool_init;

	protected function setUpRequiresC2patool(): void
	{
		$config_manager = resolve(ConfigManager::class);
		$this->has_c2patool_init = $config_manager->getValueAsInt('has_c2patool');
		Configs::set('has_c2patool', 2);
		$config_manager->invalidateCache();
		$this->has_c2patool = $config_manager->hasC2patool();
	}

	protected function tearDownRequiresC2patool(): void
	{
		Configs::set('has_c2patool', $this->has_c2patool_init);
		resolve(ConfigManager::class)->invalidateCache();
	}

	protected function assertHasC2patoolOrSkip(): void
	{
		if (!$this->has_c2patool) {
			static::markTestSkipped('c2patool is not available. Test Skipped.');
		}
	}

	abstract public static function markTestSkipped(string $message = ''): void;
}
