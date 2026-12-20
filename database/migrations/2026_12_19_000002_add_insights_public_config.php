<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

use App\Models\Extensions\BaseConfigMigration;

/**
 * Public Insights switch (Feature 135, FR-135-01, ADR-135-01).
 */
return new class() extends BaseConfigMigration {
	public const CAT = 'Gallery';

	public function getConfigs(): array
	{
		return [
			[
				'key' => 'insights_public',
				'value' => '0',
				'cat' => self::CAT,
				'type_range' => self::BOOL,
				'description' => 'Public insights',
				'details' => 'Publish insights at /insights/public, for visitors and logged-in users. They count only the photos a guest can find: in public albums without a password, with no sensitive album on the way.',
				'is_secret' => false,
				'is_expert' => false,
				'level' => 1,
			],
		];
	}
};
