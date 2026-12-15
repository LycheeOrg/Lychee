<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

use App\Models\Extensions\BaseConfigMigration;

return new class() extends BaseConfigMigration {
	public const CAT = 'Users Management';

	public function getConfigs(): array
	{
		return [
			[
				'key' => 'moderation_skip_delete_confirmation',
				'value' => '0',
				'cat' => self::CAT,
				'type_range' => self::BOOL,
				'description' => 'Delete from the moderation queue without asking first.',
				'details' => 'The Moderation page deletes the photos at once, from all the albums they are in, without showing the warning.',
				'is_secret' => false,
				'is_expert' => false,
				'level' => 0,
				'order' => 15,
				'required_keys' => null,
			],
		];
	}
};
