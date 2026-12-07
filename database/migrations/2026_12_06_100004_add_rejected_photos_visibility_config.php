<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

use App\Models\Extensions\BaseConfigMigration;

/**
 * Feature 129, FR-129-18: the hide-rejected setting, instance-wide (Q-129-22), on every edition (Q-129-28).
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
				'details' => 'Applies to every album. Visitors are users who cannot see pick and reject in an album; curators (owner, editors, users with the cull right) still see rejects, dimmed, unless they are hidden from everyone.',
				'is_expert' => false,
				'is_secret' => false,
				'level' => 0,
				'order' => 10,
			],
		];
	}
};
