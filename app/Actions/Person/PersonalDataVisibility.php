<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Actions\Person;

use App\Models\Person;
use App\Models\User;
use App\Repositories\ConfigManager;
use LycheeVerify\Contract\VerifyInterface;

/**
 * Who sees a person's birthdate and ages (Feature 128, FR-128-05, FR-128-06, FR-128-17, ADR-128-01).
 *
 * - Without the Supporter Edition: nobody.
 * - Guests: never.
 * - Admins and the user linked to the person: always.
 * - Other logged-in users: when the global display setting is on and the person does not hide it.
 *
 * Resolve it from the container once the request middleware have run (controller method injection,
 * `resolve()` in a resource): it then holds this request's settings and licence. It is not scoped on
 * purpose: Laravel keeps a scoped instance across requests outside Octane and queue workers, and it
 * would keep the licence of the first one. Settings and licence are read on each call; both are cached
 * by their own classes.
 */
final readonly class PersonalDataVisibility
{
	public function __construct(
		private ConfigManager $configs,
		private VerifyInterface $verify,
	) {
	}

	/**
	 * Whether the feature is available at all: the Supporter Edition is active (FR-128-17).
	 */
	public function isAvailable(): bool
	{
		return $this->verify->is_supporter();
	}

	public function canSeeBirthdate(?User $user, Person $person): bool
	{
		return $this->canSee($user, $person, $this->configs->getValueAsBool('ai_vision_face_birthdate_display_enabled') && !$person->is_birthdate_hidden);
	}

	public function canSeeAge(?User $user, Person $person): bool
	{
		return $this->canSee($user, $person, $this->configs->getValueAsBool('ai_vision_face_age_display_enabled') && !$person->is_age_hidden);
	}

	private function canSee(?User $user, Person $person, bool $is_shown_to_users): bool
	{
		if (!$user instanceof User || !$this->isAvailable()) {
			return false;
		}

		return $user->may_administrate === true || $person->user_id === $user->id || $is_shown_to_users;
	}
}
