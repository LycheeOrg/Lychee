<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

use App\Legacy\BaseConfigMigration;

return new class() extends BaseConfigMigration {
	public function getConfigs(): array
	{
		return [
			[
				'key' => 'apply_composer_update',
				'value' => '0',
				'confidentiality' => '3',
				'cat' => 'Admin',
				'type_range' => self::BOOL,
				'description' => '',
			],
		];
	}
};
