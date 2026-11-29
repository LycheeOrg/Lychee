<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace Tests;

use PHPUnit\Event\TestRunner\Finished;
use PHPUnit\Event\TestRunner\FinishedSubscriber as FinishedSubscriberInterface;
use Tests\Support\SharedFixtures;

/**
 * Removes the shared Feature_v2 fixtures when the PHPUnit run finishes, and reports how often they were built
 * (Feature 120, FR-120-13).
 */
final class FinishedSubscriber implements FinishedSubscriberInterface
{
	use CreatesApplication;

	public function notify(Finished $event): void
	{
		if (SharedFixtures::builds() === 0) {
			return;
		}
		if (SharedFixtures::isBuilt()) {
			$this->createApplication();
			SharedFixtures::release();
		}
		fwrite(STDERR, PHP_EOL . SharedFixtures::summary() . PHP_EOL);
	}
}
