<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

use App\Models\Extensions\BaseConfigMigrationReversed;

return new class() extends BaseConfigMigrationReversed {
	public function getConfigs(): array
	{
		return [
			[
				'key' => 'use_job_queues',
				'value' => '0',
				'is_secret' => false,
				'cat' => 'Image Processing',
				'type_range' => self::BOOL,
				'description' => 'Use job queues instead of directly live connection.',
				'order' => 17,
				'details' => '',
				'not_on_docker' => false,
				'level' => 0,
				'is_expert' => true,
			],
		];
	}
};

