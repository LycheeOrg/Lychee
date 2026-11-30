<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace Tests\Unit\Actions\Diagnostics;

use App\Actions\Diagnostics\Pipes\Checks\OpCacheCheck;
use Tests\AbstractTestCase;

/**
 * The check itself cannot be driven end to end: once `opcache.enable` is
 * switched off at runtime it cannot be switched back on for the rest of the
 * process. These tests pin the decision on the configuration shape instead.
 */
class OpCacheCheckTest extends AbstractTestCase
{
	public function testEnabledConfigurationIsEnabled(): void
	{
		$this->assertTrue(OpCacheCheck::isEnabled(['directives' => ['opcache.enable' => true]]));
	}

	public function testDisabledConfigurationIsNotEnabled(): void
	{
		// opcache_get_configuration() reports the directive as a bool, never as the string '0'.
		$this->assertFalse(OpCacheCheck::isEnabled(['directives' => ['opcache.enable' => false]]));
	}

	public function testMissingDirectiveIsNotEnabled(): void
	{
		$this->assertFalse(OpCacheCheck::isEnabled(['directives' => []]));
	}

	public function testUnavailableConfigurationIsNotEnabled(): void
	{
		$this->assertFalse(OpCacheCheck::isEnabled(false));
	}
}
