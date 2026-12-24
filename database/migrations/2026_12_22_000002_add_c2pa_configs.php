<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

use App\Models\Extensions\BaseConfigMigration;

/**
 * Feature 138 (FR-138-02, FR-138-08): the Content Credentials settings.
 *
 * `c2pa_enabled` turns the validation of C2PA manifests and its display on
 * and off; `c2pa_visibility` names who sees the result; the trust lists are
 * refreshed weekly unless `c2pa_trust_refresh_enabled` is off. Every
 * edition. `has_c2patool` and `c2patool_path` mirror the ExifTool pair.
 * Filed under Image Processing, after the XMP settings.
 */
return new class() extends BaseConfigMigration {
	public const CAT = 'Image Processing';

	public function getConfigs(): array
	{
		return [
			[
				'key' => 'c2pa_enabled',
				'value' => '1',
				'cat' => self::CAT,
				'type_range' => self::BOOL,
				'description' => 'Validate Content Credentials',
				'details' => 'Validate the C2PA manifest (Content Credentials) of uploaded files with c2patool and show the result. Needs c2patool on the server; uploads are never refused.',
				'is_expert' => false,
				'is_secret' => false,
				'level' => 0,
				'order' => 53,
				'required_keys' => null,
			],
			[
				'key' => 'c2pa_visibility',
				'value' => 'owner',
				'cat' => self::CAT,
				'type_range' => 'guest|authenticated|owner|admin',
				'description' => 'Who sees Content Credentials',
				'details' => 'guest, anyone who can open the album; authenticated, logged-in users who can open it; owner, the album owner (in smart albums and Unsorted, the photo owner); admin, administrators only. Administrators always see them.',
				'is_expert' => false,
				'is_secret' => false,
				'level' => 0,
				'order' => 54,
				'required_keys' => 'c2pa_enabled',
			],
			[
				'key' => 'c2pa_trust_refresh_enabled',
				'value' => '1',
				'cat' => self::CAT,
				'type_range' => self::BOOL,
				'description' => 'Refresh the C2PA trust lists',
				'details' => 'Download the official C2PA trust lists from GitHub once a week. When off, the lists downloaded last stay in use, or those shipped with Lychee if none were downloaded.',
				'is_expert' => false,
				'is_secret' => false,
				'level' => 0,
				'order' => 55,
				'required_keys' => 'c2pa_enabled',
			],
			[
				'key' => 'has_c2patool',
				'value' => '2',
				'cat' => self::CAT,
				'type_range' => '0|1|2',
				'description' => 'Defines whether c2patool is available',
				'details' => '0: not available, 1: available, 2: not tested yet.',
				'is_expert' => true,
				'is_secret' => false,
				'level' => 0,
				'order' => 32767,
				'required_keys' => null,
			],
			[
				'key' => 'c2patool_path',
				'value' => '',
				'cat' => self::CAT,
				'type_range' => 'string',
				'description' => 'Path to the binary of c2patool',
				'details' => 'Leave empty to find c2patool through the PATH of the server.',
				'is_expert' => true,
				'is_secret' => true,
				'level' => 0,
				'order' => 32767,
				'required_keys' => null,
			],
		];
	}
};
