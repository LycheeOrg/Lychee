<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

use App\Models\Extensions\BaseConfigMigration;

/**
 * Feature 129, FR-129-18: instance default of the hide-rejected setting (Pro).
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
				'description' => 'Who rejected photos are hidden from in an album',
				'details' => 'Default for albums set to "Default". Visitors are users who cannot see pick and reject in the album; curators (owner, editors, users with the cull right) still see rejects, dimmed, unless they are hidden from everyone.',
				'is_expert' => false,
				'is_secret' => false,
				'level' => 2,
				'order' => 10,
			],
		];
	}
};
