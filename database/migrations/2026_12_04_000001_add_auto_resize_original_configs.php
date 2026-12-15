<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

use App\Models\Extensions\BaseConfigMigration;

/**
 * Feature 126: settings of the auto-resize of originals (DO-126-01).
 * Supporter Edition (level 1) and v8 only; the four dependent keys require
 * the main switch, so the settings page dims them while it is off.
 * Placed after the embed-metadata settings, which also rewrite originals.
 */
return new class() extends BaseConfigMigration {
	public const CAT = 'Image Processing';
	public const REQUIRES = 'auto_resize_original_enabled';

	public function getConfigs(): array
	{
		return [
			[
				'key' => 'auto_resize_original_enabled',
				'value' => '0',
				'cat' => self::CAT,
				'type_range' => self::BOOL,
				'description' => 'Resize the original image at upload when it exceeds the limits below.',
				'details' => '<span class="pi pi-exclamation-triangle text-orange-500 mr-1"></span> Rewrites the original file of every new photo larger than the limits below. <b>The full-size file is not kept and cannot be restored.</b> This also applies when "Keep Original image untouched" is on. Videos, PDFs, RAW files, GIFs, 360° photos and photos imported as symbolic links are never resized. With the GD library, EXIF data is kept only when exiftool is available.',
				'is_secret' => false,
				'is_expert' => true,
				'level' => 1,
				'order' => 42,
				'required_keys' => null,
			],
			[
				'key' => 'auto_resize_original_max_long_edge',
				'value' => '3840',
				'cat' => self::CAT,
				'type_range' => self::INT,
				'description' => 'Maximum length of the longest side of the original image (px).',
				'details' => '0 means no limit on this side. When both limits are 0, nothing is resized.',
				'is_secret' => false,
				'is_expert' => true,
				'level' => 1,
				'order' => 43,
				'required_keys' => self::REQUIRES,
			],
			[
				'key' => 'auto_resize_original_max_short_edge',
				'value' => '2160',
				'cat' => self::CAT,
				'type_range' => self::INT,
				'description' => 'Maximum length of the shortest side of the original image (px).',
				'details' => '0 means no limit on this side. When both limits are 0, nothing is resized.',
				'is_secret' => false,
				'is_expert' => true,
				'level' => 1,
				'order' => 44,
				'required_keys' => self::REQUIRES,
			],
			[
				'key' => 'auto_resize_original_update_checksum',
				'value' => '0',
				'cat' => self::CAT,
				'type_range' => self::BOOL,
				'description' => 'Update the stored checksum after resizing.',
				'details' => 'When on, the photo\'s checksum follows the resized file. The checksum of the uploaded file is always kept, so uploading the full-size file again is still found as a duplicate.',
				'is_secret' => false,
				'is_expert' => true,
				'level' => 1,
				'order' => 45,
				'required_keys' => self::REQUIRES,
			],
			[
				'key' => 'auto_resize_original_existing_enabled',
				'value' => '0',
				'cat' => self::CAT,
				'type_range' => self::BOOL,
				'description' => 'Allow resizing photos already in the library.',
				'details' => 'Shows a task on the Maintenance page and allows <code>php artisan lychee:resize-originals</code>. Turning this on changes no file by itself.',
				'is_secret' => false,
				'is_expert' => true,
				'level' => 1,
				'order' => 46,
				'required_keys' => self::REQUIRES,
			],
		];
	}
};
