<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

use App\Models\Extensions\BaseConfigMigration;

/**
 * Feature 130: sign in with a link sent by mail (Pro settings).
 */
return new class() extends BaseConfigMigration {
	public const CAT = 'Users Management';

	public function getConfigs(): array
	{
		return [
			[
				'key' => 'magic_link_enabled',
				'value' => '0',
				'cat' => self::CAT,
				'type_range' => self::BOOL,
				'description' => 'Allow signing in with a link sent by email.',
				'details' => 'When a user types an email address in the login form, a button sends a sign-in link to that address. Needs Lychee Pro and a mail configuration (MAIL_* in .env). Accounts sharing an email address and LDAP accounts cannot use it.',
				'is_expert' => false,
				'is_secret' => false,
				'level' => 2,
				'order' => 4,
				'required_keys' => null,
			],
			[
				'key' => 'magic_link_lifetime',
				'value' => '5',
				'cat' => self::CAT,
				'type_range' => self::POSITIVE,
				'description' => 'Sign-in link lifetime (minutes).',
				'details' => 'A sign-in link works until it expires, as many times as it is opened.',
				'is_expert' => false,
				'is_secret' => false,
				'level' => 2,
				'order' => 5,
				'required_keys' => 'magic_link_enabled',
			],
		];
	}
};
