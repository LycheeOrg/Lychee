<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

use App\Models\Extensions\BaseConfigMigration;

/**
 * Feature 129, FR-129-18: the hide-rejected setting, instance-wide (Q-129-22),
 * Pro to change and applied on every edition (Q-129-28, Q-129-34).
 */
return new class() extends BaseConfigMigration {
	public const CAT = 'Gallery';

	public function getConfigs(): array
	{
		return [
			[
				'key' => 'rejected_photos_visibility',
				'value' => 'shown',
				'cat' => self::CAT,
				'type_range' => 'shown|hidden_from_visitors|hidden_from_everyone',
				'description' => 'Who rejected photos are hidden from',
				'details' => 'Applies to every album. Visitors are guests, who are not logged in. Users who see pick and reject in an album see its rejects dimmed, or can show them when they are hidden from everyone; other users do not receive rejects hidden from everyone.',
				'is_expert' => false,
				'is_secret' => false,
				'level' => 2,
				'order' => 10,
			],
		];
	}
};
