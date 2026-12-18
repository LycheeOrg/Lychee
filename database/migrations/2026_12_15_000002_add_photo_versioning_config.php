<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

use App\Models\Extensions\BaseConfigMigration;

/**
 * Feature 134 (FR-134-01, DO-134-02): the switch that makes an upload into
 * an album holding a photo of the same name a new version of that photo.
 * Pro, off by default. Filed under Image Processing, after the Feature 132
 * settings.
 */
return new class() extends BaseConfigMigration {
	public const CAT = 'Image Processing';

	public function getConfigs(): array
	{
		return [
			[
				'key' => 'photo_versioning_enabled',
				'value' => '0',
				'cat' => self::CAT,
				'type_range' => self::BOOL,
				'description' => 'Keep versions of re-uploaded photos',
				'details' => 'An upload into an album that holds one photo with the same name (file name without extension, compared with the title) replaces that photo\'s image and keeps the previous one as a version. Only the owner of the photo or an administrator, with a trusted upload, creates versions.',
				'is_expert' => false,
				'is_secret' => false,
				'level' => 2,
				'order' => 53,
				'required_keys' => null,
			],
		];
	}
};
