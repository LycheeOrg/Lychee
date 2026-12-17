<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

use App\Models\Extensions\BaseConfigMigration;

/**
 * Feature 129: the culling settings, instance-wide, Pro to change and filed
 * under Pro (Q-129-34, Q-129-43). `culling_enabled`, off by default, turns
 * cull statuses and colour labels off altogether, reading and hiding included
 * (FR-129-21, Q-129-41, Q-129-42); its stored value applies on every edition.
 * The two others need it: who rejected photos are hidden from (FR-129-18,
 * Q-129-22) and who sees culling values (FR-129-08, Q-129-32).
 */
return new class() extends BaseConfigMigration {
	public const CAT = 'Mod Pro';

	public function getConfigs(): array
	{
		return [
			[
				'key' => 'culling_enabled',
				'value' => '0',
				'cat' => self::CAT,
				'type_range' => self::BOOL,
				'description' => 'Enable culling and colour labels',
				'details' => 'Pick, reject and colour labels for each photo in an album. When off, nobody can set or see them and rejected photos are not hidden; stored values are kept.',
				'is_expert' => false,
				'is_secret' => false,
				'level' => 2,
				'order' => 13,
				'required_keys' => null,
			],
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
				'order' => 14,
				'required_keys' => 'culling_enabled',
			],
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
				'order' => 15,
				'required_keys' => 'culling_enabled',
			],
		];
	}
};
