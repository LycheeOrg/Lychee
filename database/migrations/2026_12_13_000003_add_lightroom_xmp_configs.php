<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

use App\Models\Extensions\BaseConfigMigration;

/**
 * Feature 132 (FR-132-06): the Lightroom and XMP settings.
 *
 * The develop edit is always stored at import (G1, D8); the three Lightroom
 * settings, Supporter Edition, govern who sees it and who exports it as a
 * preset. The three XMP settings, on every edition, govern the mapping of
 * the XMP rating and colour label onto Lychee values at import and in the
 * maintenance backfill. Filed under Image Processing, after the auto-resize
 * settings.
 */
return new class() extends BaseConfigMigration {
	public const CAT = 'Image Processing';

	public function getConfigs(): array
	{
		return [
			[
				'key' => 'lightroom_enabled',
				'value' => '1',
				'cat' => self::CAT,
				'type_range' => self::BOOL,
				'description' => 'Show Lightroom edits',
				'details' => 'Show the Lightroom develop settings read from photo files and let them be exported as presets. They are always stored at import: turning this off only hides them.',
				'is_expert' => false,
				'is_secret' => false,
				'level' => 1,
				'order' => 47,
				'required_keys' => null,
			],
			[
				'key' => 'lightroom_visibility',
				'value' => 'owner',
				'cat' => self::CAT,
				'type_range' => 'guest|authenticated|owner|admin',
				'description' => 'Who sees Lightroom edits',
				'details' => 'guest, anyone who can open the album; authenticated, logged-in users who can open it; owner, the album owner (in smart albums and Unsorted, the photo owner); admin, administrators only. Administrators always see them.',
				'is_expert' => false,
				'is_secret' => false,
				'level' => 1,
				'order' => 48,
				'required_keys' => 'lightroom_enabled',
			],
			[
				'key' => 'lightroom_preset_export',
				'value' => 'owner',
				'cat' => self::CAT,
				'type_range' => 'none|guest|authenticated|owner|admin',
				'description' => 'Who can export Lightroom presets',
				'details' => 'Only users who can see a Lightroom edit can export it. none, nobody, administrators included; guest, anyone who can open the album; authenticated, logged-in users; owner, the album owner (in smart albums and Unsorted, the photo owner); admin, administrators only.',
				'is_expert' => false,
				'is_secret' => false,
				'level' => 1,
				'order' => 49,
				'required_keys' => 'lightroom_enabled',
			],
			[
				'key' => 'xmp_import_rating',
				'value' => '1',
				'cat' => self::CAT,
				'type_range' => self::BOOL,
				'description' => 'Import XMP rating',
				'details' => 'At import, a rating of 1 to 5 stars in the file becomes the owner’s star rating, and a Lightroom reject rejects the photo in its album. Existing ratings and cull statuses are kept.',
				'is_expert' => false,
				'is_secret' => false,
				'level' => 0,
				'order' => 50,
				'required_keys' => null,
			],
			[
				'key' => 'xmp_import_colour_label',
				'value' => '1',
				'cat' => self::CAT,
				'type_range' => self::BOOL,
				'description' => 'Import XMP colour label',
				'details' => 'At import into an album, the colour label of the file (red, yellow, green, blue or purple, in English or in another Lightroom language) becomes the photo’s colour label in that album. Existing labels are kept.',
				'is_expert' => false,
				'is_secret' => false,
				'level' => 0,
				'order' => 51,
				'required_keys' => null,
			],
			[
				'key' => 'xmp_backfill_rating',
				'value' => '0',
				'cat' => self::CAT,
				'type_range' => self::BOOL,
				'description' => 'Apply XMP rating in maintenance',
				'details' => 'When the maintenance page checks older photos for XMP data, also apply their rating: 1 to 5 stars become the owner’s star rating and a Lightroom reject rejects the photo in every album it is in. Existing ratings and cull statuses are kept.',
				'is_expert' => false,
				'is_secret' => false,
				'level' => 0,
				'order' => 52,
				'required_keys' => null,
			],
		];
	}
};
