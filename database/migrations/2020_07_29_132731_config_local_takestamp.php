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
				'key' => 'local_takestamp_video_formats',
				'value' => '.avi|.mov',
				'confidentiality' => '2',
				'cat' => 'Image Processing',
				'type_range' => '',
				'description' => '',
			],
		];
	}
};
