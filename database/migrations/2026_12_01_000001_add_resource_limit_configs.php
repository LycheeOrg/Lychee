<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

use App\Enum\ConfigType;
use App\Models\Extensions\BaseConfigMigration;

/**
 * Resource limits that were hardcoded: the size of a file imported via URL
 * and the canvas GD may decode.
 */
return new class() extends BaseConfigMigration {
	public const IMPORT = 'import';
	public const PROCESSING = 'Image Processing';

	public function getConfigs(): array
	{
		return [
			[
				'key' => 'import_via_url_max_size',
				'value' => '1GB',
				'cat' => self::IMPORT,
				'type_range' => ConfigType::FILE_SIZE->value,
				'description' => 'Maximum size of a file imported via URL',
				'details' => 'Format: a number followed by B, KB, MB, GB or TB (e.g. "1GB"). The download is aborted as soon as it exceeds this size.',
				'is_secret' => false,
				'is_expert' => true,
				'level' => 0,
				'order' => 15,
				'required_keys' => null,
			],
			[
				'key' => 'gd_max_megapixels',
				'value' => '300',
				'cat' => self::PROCESSING,
				'type_range' => ConfigType::POSTIIVE->value,
				'description' => 'Maximum image size in megapixels decoded with GD',
				'details' => 'Images whose width × height exceeds this limit are refused before the GD library decodes them. This protects against decompression bombs: small files declaring a huge canvas. GD needs about 4 bytes per pixel, so 300 megapixels take about 1.2 GB of memory.',
				'is_secret' => false,
				'is_expert' => true,
				'level' => 0,
				'order' => 96,
				'required_keys' => null,
			],
		];
	}
};
