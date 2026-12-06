<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Http\Controllers\AiVision;

use App\Exceptions\AiVision\DifferentPersonAlreadyClaimedException;
use App\Exceptions\AiVision\PersonAlreadyClaimedException;
use App\Http\Requests\Person\ClaimPersonRequest;
use App\Http\Requests\Person\MergePersonRequest;
use App\Http\Requests\Person\UnclaimPersonRequest;
use App\Http\Resources\Models\PersonResource;
use App\Models\Face;
use App\Models\Person;
use App\Policies\AiVisionPolicy;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Controller for Person claim, admin override, and merge actions.
 */
class PersonClaimController extends Controller
{
	/**
	 * Claim a Person by linking it to the authenticated user.
	 * Admin can force-claim (overriding existing link).
	 * Non-admin cannot claim if ai_vision_face_allow_user_claim is false.
	 *
	 * @return PersonResource
	 *
	 * @throws PersonAlreadyClaimedException
	 * @throws DifferentPersonAlreadyClaimedException
	 */
	public function claim(ClaimPersonRequest $request, string $id): PersonResource
	{
		/** @var \App\Models\User $user */
		$user = Auth::user();
		$person = $request->person;

		if (!$user->may_administrate) {
			// Non-admin: conflict if already claimed by another user
			if ($person->user_id !== null && $person->user_id !== $user->id) {
				throw new PersonAlreadyClaimedException();
			}

			// Non-admin: ensure user doesn't already have a different person
			$existing = Person::where('user_id', '=', $user->id)->where('id', '!=', $person->id)->first();
			if ($existing !== null) {
				throw new DifferentPersonAlreadyClaimedException();
			}
		} else {
			// Admin force-claim: clear any existing link for this user
			Person::where('user_id', '=', $user->id)->where('id', '!=', $person->id)->update(['user_id' => null]);
		}

		$person->user_id = $user->id;
		$person->save();

		return PersonResource::fromModel($person->fresh());
	}

	/**
	 * Unclaim a Person — remove the user_id link.
	 * Only the linked user or admin can unclaim.
	 */
	public function unclaim(UnclaimPersonRequest $request, string $id): void
	{
		$person = $request->person;

		$person->user_id = null;
		$person->save();
	}

	/**
	 * Merge source Person into target Person.
	 * All Face records from source are reassigned to target; source is deleted.
	 *
	 * URL: POST /Person/{id}/merge where {id} is the TARGET person (kept).
	 * Body: source_person_id = the person to be destroyed.
	 *
	 * @return PersonResource
	 */
	public function merge(MergePersonRequest $request, string $id): PersonResource
	{
		$source_id = $request->source_person->id;

		$target = DB::transaction(function () use ($id, $source_id): Person {
			// Lock both rows, so an edit committed while the merge runs (a birthdate, FR-128-11)
			// is not overwritten by the save below.
			// On SQLite lockForUpdate() is a no-op: the IMMEDIATE transaction mode (config/database.php)
			// takes the write lock before these reads instead.
			$target = Person::query()->lockForUpdate()->findOrFail($id);
			$source = Person::query()->lockForUpdate()->findOrFail($source_id);

			// Reassign all faces from source to target
			Face::where('person_id', '=', $source->id)->update(['person_id' => $target->id]);

			// Delete source person
			$source->delete();

			// Recount denormalized counters after the bulk update.
			$target->face_count = Face::where('person_id', '=', $target->id)->where('is_dismissed', '=', false)->count();
			$target->photo_count = Face::where('person_id', '=', $target->id)->where('is_dismissed', '=', false)->distinct('photo_id')->count('photo_id');
			$this->takeBirthdate($target, $source);
			$target->save();

			return $target;
		});

		return PersonResource::fromModel($target->fresh());
	}

	/**
	 * The target keeps its birthdate; without one, it takes the source's,
	 * when the caller may change the target's birthdate (Feature 128, FR-128-11).
	 */
	private function takeBirthdate(Person $target, Person $source): void
	{
		if ($target->birthdate !== null || $source->birthdate === null ||
			!Gate::check(AiVisionPolicy::CAN_EDIT_PERSON_BIRTHDATE, [Person::class, $target])) {
			return;
		}

		$target->birthdate = $source->birthdate;
		$target->is_birthdate_year_only = $source->is_birthdate_year_only;
		$target->is_birthdate_hidden = $source->is_birthdate_hidden;
		$target->is_age_hidden = $source->is_age_hidden;
	}
}
