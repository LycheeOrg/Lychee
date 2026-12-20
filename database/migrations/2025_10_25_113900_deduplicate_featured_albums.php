<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

use App\Models\Extensions\BaseConfigMigration;

return new class() extends BaseConfigMigration {
	public const MOD_SMART_ALBUMS = 'Smart Albums';

	public function getConfigs(): array
	{
		return [
			[
				'key' => 'deduplicate_pinned_albums',
				'value' => '0',
				'cat' => self::MOD_SMART_ALBUMS,
				'type_range' => self::BOOL,
				'description' => 'Deduplicate featured albums.',
				'details' => 'Featured albums will only appear once on the main gallery page.',
				'is_secret' => false,
				'is_expert' => false,
				'order' => 22,
				'not_on_docker' => false,
				'level' => 0,
			],
		];
	}
};
