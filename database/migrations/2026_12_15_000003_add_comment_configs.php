<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

use App\Models\Extensions\BaseConfigMigration;

/**
 * Feature 133 (FR-133-02, Q-133-05 A, Q-133-12 B, Q-133-13 A): the comment
 * switches, Pro, v8 only. `comments_enabled` turns comments off for every
 * album, reading included, stored comments and album switches kept (D10).
 * `comments_default` is the value of the albums left on Default.
 * `comments_guest_enabled` is the same off switch for guests, and
 * `comments_guest_default` the value of the albums left on Default for
 * guests (R2, R16, ADR-133-01).
 */
return new class() extends BaseConfigMigration {
	public const CAT = 'Mod Pro';

	public function getConfigs(): array
	{
		return [
			[
				'key' => 'comments_enabled',
				'value' => '0',
				'cat' => self::CAT,
				'type_range' => self::BOOL,
				'description' => 'Enable album comments',
				'details' => 'Logged-in users who can open an album comment on it and on its photos, once the album turns comments on in its settings. When off, nobody can read or write comments; stored comments are kept.',
				'is_expert' => false,
				'is_secret' => false,
				'level' => 2,
				'order' => 30,
				'required_keys' => null,
			],
			[
				'key' => 'comments_default',
				'value' => '0',
				'cat' => self::CAT,
				'type_range' => self::BOOL,
				'description' => 'Comments on by default',
				'details' => 'Albums left on Default in their settings take comments when this is on. Albums set to Enabled or Disabled ignore it.',
				'is_expert' => false,
				'is_secret' => false,
				'level' => 2,
				'order' => 31,
				'required_keys' => 'comments_enabled',
			],
			[
				'key' => 'comments_guest_enabled',
				'value' => '0',
				'cat' => self::CAT,
				'type_range' => self::BOOL,
				'description' => 'Allow guests to comment',
				'details' => 'Guests who can open an album that lets them in read its comments and write under a name they type. When this is off, guests see no comments anywhere. Their posts are limited to five per ten minutes.',
				'is_expert' => false,
				'is_secret' => false,
				'level' => 2,
				'order' => 32,
				'required_keys' => 'comments_enabled',
			],
			[
				'key' => 'comments_guest_default',
				'value' => '0',
				'cat' => self::CAT,
				'type_range' => self::BOOL,
				'description' => 'Guest comments on by default',
				'details' => 'Albums left on Default for guest comments in their settings let guests in when this is on. Albums set to Enabled or Disabled ignore it.',
				'is_expert' => false,
				'is_secret' => false,
				'level' => 2,
				'order' => 33,
				'required_keys' => 'comments_guest_enabled',
			],
		];
	}
};
