<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

use App\Models\Extensions\BaseConfigMigration;

/**
 * Feature 128: global switches for the display of birthdates and ages of people (Supporter Edition settings, FR-128-17).
 */
return new class() extends BaseConfigMigration {
	public const CAT = 'AI Vision';

	public function getConfigs(): array
	{
		return [
			[
				'key' => 'ai_vision_face_birthdate_display_enabled',
				'value' => '0',
				'cat' => self::CAT,
				'type_range' => self::BOOL,
				'description' => 'Show birthdates of people to logged-in users',
				'details' => 'Guests never see birthdates. Admins and the user linked to a person always see that person\'s birthdate. A person can also hide their birthdate from other users.',
				'is_expert' => false,
				'is_secret' => false,
				'level' => 1,
				'order' => 16,
				'required_keys' => 'ai_vision_enabled,ai_vision_face_enabled',
			],
			[
				'key' => 'ai_vision_face_age_display_enabled',
				'value' => '1',
				'cat' => self::CAT,
				'type_range' => self::BOOL,
				'description' => 'Show ages of people to logged-in users',
				'details' => 'The age is computed from the person\'s birthdate and shown on their faces, on their photos (from the date the photo was taken) and on their card. Guests never see ages. Admins and the user linked to a person always see that person\'s age. A person can also hide their age from other users.',
				'is_expert' => false,
				'is_secret' => false,
				'level' => 1,
				'order' => 17,
				'required_keys' => 'ai_vision_enabled,ai_vision_face_enabled',
			],
		];
	}
};
