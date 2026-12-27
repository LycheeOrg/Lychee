<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

use App\Models\Extensions\BaseConfigMigration;

/**
 * Feature 141: photos and images in `GET /sitemap.xml` (CFG-141-01, CFG-141-02),
 * right after the settings of Feature 117.
 */
return new class() extends BaseConfigMigration {
	public const BASICS = 'config';

	public function getConfigs(): array
	{
		return [
			[
				'key' => 'sitemap_photos',
				'value' => '0',
				'cat' => self::BASICS,
				'type_range' => self::BOOL,
				'is_secret' => false,
				'description' => 'List photos in the sitemap',
				'details' => 'Adds the page of every photo a guest can see in the listed albums. A sitemap holds at most 50,000 addresses, albums come first.',
				'level' => 0,
				'order' => 105,
				'is_expert' => false,
				'required_keys' => 'sitemap_enable',
			],
			[
				'key' => 'sitemap_images',
				'value' => '0',
				'cat' => self::BASICS,
				'type_range' => self::BOOL,
				'is_secret' => false,
				'description' => 'Add images to the photos in the sitemap',
				'details' => 'Only for albums with full photo access. No images are added while secure or temporary image links are enabled.',
				'level' => 0,
				'order' => 106,
				'is_expert' => false,
				'required_keys' => 'sitemap_enable,sitemap_photos',
			],
		];
	}
};
