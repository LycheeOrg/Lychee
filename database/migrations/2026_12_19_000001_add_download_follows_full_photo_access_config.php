<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

use App\Models\Extensions\BaseConfigMigration;

return new class() extends BaseConfigMigration {
	public const CAT = 'access_permissions';

	public function getConfigs(): array
	{
		return [
			[
				'key' => 'download_follows_full_photo_access',
				'value' => '0',
				'cat' => self::CAT,
				'type_range' => self::BOOL,
				'description' => 'Downloads follow the full photo access',
				'details' => 'When enabled, users without full photo access download at most the Medium HiDPI size (or Medium): originals, RAW files and live photo videos are replaced by it. Videos and photos without a medium size are downloaded as shown.',
				'is_secret' => false,
				'is_expert' => false,
				'level' => 0,
				'order' => 4,
			],
		];
	}
};
