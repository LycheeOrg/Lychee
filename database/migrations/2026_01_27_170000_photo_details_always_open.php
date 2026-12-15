<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

use App\Models\Extensions\BaseConfigMigration;

return new class() extends BaseConfigMigration {
	public const MOD_GALLERY = 'Gallery';

	public function getConfigs(): array
	{
		return [
			[
				'key' => 'enable_photo_details_always_open',
				'value' => '0',
				'cat' => self::MOD_GALLERY,
				'type_range' => self::BOOL,
				'description' => 'Photo details always visible.',
				'details' => 'When opening the photo view, the photo details drawer is always visible.',
				'is_secret' => false,
				'is_expert' => true,
				'order' => 80,
				'not_on_docker' => false,
				'level' => 0,
			],
		];
	}
};
