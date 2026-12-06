<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Person;

use App\Models\Person;
use App\Models\User;

/**
 * Who sees a person's birthdate and ages (Feature 128, FR-128-05, FR-128-06, FR-128-17, ADR-128-01). Pure.
 *
 * - Without the Supporter Edition: nobody.
 * - Guests: never.
 * - Admins and the user linked to the person: always.
 * - Other logged-in users: when the global display setting is on and the person does not hide it.
 */
class PersonalDataVisibility
{
	/**
	 * @param bool $is_display_enabled value of `ai_vision_face_birthdate_display_enabled`
	 * @param bool $is_supporter       whether the Supporter Edition is active
	 */
	public static function canSeeBirthdate(?User $user, Person $person, bool $is_display_enabled, bool $is_supporter): bool
	{
		return self::canSee($user, $person, $is_display_enabled && !$person->is_birthdate_hidden, $is_supporter);
	}

	/**
	 * @param bool $is_display_enabled value of `ai_vision_face_age_display_enabled`
	 * @param bool $is_supporter       whether the Supporter Edition is active
	 */
	public static function canSeeAge(?User $user, Person $person, bool $is_display_enabled, bool $is_supporter): bool
	{
		return self::canSee($user, $person, $is_display_enabled && !$person->is_age_hidden, $is_supporter);
	}

	private static function canSee(?User $user, Person $person, bool $is_shown_to_users, bool $is_supporter): bool
	{
		if (!$is_supporter || $user === null) {
			return false;
		}

		return $user->may_administrate === true || $person->user_id === $user->id || $is_shown_to_users;
	}
}
