<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

use App\Models\Extensions\BaseConfigMigration;

/**
 * Feature 140 (FR-140-01): the light/dark watermark settings.
 *
 * `watermark_auto_color` turns the choice on; `watermark_photo_id_dark` names
 * the dark watermark; `watermark_dark_threshold` is the brightness above which
 * the dark watermark is used. Off by default.
 */
return new class() extends BaseConfigMigration {
	public const MOD_WATERMARKER = 'Mod Watermarker';

	public function getConfigs(): array
	{
		return [
			[
				'key' => 'watermark_auto_color',
				'value' => '0',
				'cat' => self::MOD_WATERMARKER,
				'type_range' => self::BOOL,
				'description' => 'Choose the light or dark watermark automatically',
				'details' => 'Uses the dark watermark on a photo when the area under the watermark on its largest watermarked size is brighter than the threshold, otherwise the light one (Watermark photo id); all sizes of a photo get the same one. A photo can be set to Automatic, Light or Dark in its edit form; changing it watermarks that photo\'s copies again. Changing these settings applies to photos watermarked from now on and does not change existing copies.',
				'is_secret' => false,
				'is_expert' => false,
				'level' => 1,
				'order' => 16,
				'required_keys' => 'watermark_enabled',
			],
			[
				'key' => 'watermark_photo_id_dark',
				'value' => '',
				'cat' => self::MOD_WATERMARKER,
				'type_range' => self::STRING,
				'description' => 'Dark watermark photo id',
				'details' => 'Photo Id (24 character sequence) of the dark version of the watermark, with the same aspect ratio as the light one. Empty: the light watermark is always used.',
				'is_secret' => false,
				'is_expert' => false,
				'level' => 1,
				'order' => 17,
				'required_keys' => 'watermark_enabled,watermark_auto_color',
			],
			[
				'key' => 'watermark_dark_threshold',
				'value' => '55',
				'cat' => self::MOD_WATERMARKER,
				'type_range' => self::PERCENT_RANGE,
				'description' => 'Brightness from which the dark watermark is used, in %',
				'details' => 'Mean brightness of the area under the watermark: 0 = black, 100 = white. Lower values use the dark watermark more often; 100 means the automatic choice never picks dark.',
				'is_secret' => false,
				'is_expert' => false,
				'level' => 1,
				'order' => 18,
				'required_keys' => 'watermark_enabled,watermark_auto_color',
			],
		];
	}
};
