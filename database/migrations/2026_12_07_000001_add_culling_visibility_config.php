<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

use App\Models\Extensions\BaseConfigMigration;

/**
 * Feature 129, FR-129-08: who receives cull statuses and colour labels
 * (Q-129-32), Pro to change and applied on every edition (Q-129-34).
 */
return new class() extends BaseConfigMigration {
	public const CAT = 'Gallery';

	public function getConfigs(): array
	{
		return [
			[
				'key' => 'culling_visibility',
				'value' => 'editor',
				'cat' => self::CAT,
				'type_range' => 'anonymous|authenticated|editor',
				'description' => 'Who sees pick, reject and colour labels',
				'details' => 'Applies to every album: anonymous, everyone who can open the album; authenticated, logged-in users who can open it; editor, users who may edit it. Administrators always see them. Users with the cull right can set them without seeing them.',
				'is_expert' => false,
				'is_secret' => false,
				'level' => 2,
				'order' => 9,
			],
		];
	}
};
