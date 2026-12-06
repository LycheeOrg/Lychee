<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Http\Resources\Models;

use App\Actions\Person\PersonalDataVisibility;
use App\Http\Resources\Rights\PhotoRightsResource;
use App\Models\Face;
use App\Models\Photo;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript()]
class PhotoFacesResource extends Data
{
	/** @var FaceResource[] */
	#[LiteralTypeScriptType('App.Http.Resources.Models.FaceResource[]')]
	public array $faces = [];
	public int $hidden_face_count = 0;
	public PhotoRightsResource $rights;

	public function __construct(Photo $photo)
	{
		/** @var User|null $user */
		$user = Auth::user();
		$is_admin = $user?->may_administrate === true;
		$is_age_enabled = request()->configs()->getValueAsBool('ai_vision_face_age_display_enabled');
		$is_supporter = request()->verify()->is_supporter();

		foreach ($photo->faces as $face) {
			/** @var Face $face */
			if ($face->is_dismissed) {
				continue;
			}

			// Unassigned face or searchable person: always include.
			if ($face->person_id === null || ($face->person !== null && $face->person->is_searchable)) {
				$this->faces[] = new FaceResource($face, $this->ageOf($face, $photo, $user, $is_age_enabled, $is_supporter));
				continue;
			}

			// Non-searchable person: visible only to the linked user or admin.
			if ($is_admin || ($user !== null && $face->person?->user_id === $user->id)) {
				$this->faces[] = new FaceResource($face, $this->ageOf($face, $photo, $user, $is_age_enabled, $is_supporter));
			} else {
				$this->hidden_face_count++;
			}
		}

		$this->rights = new PhotoRightsResource($photo->albums->first(), $photo);
	}

	/**
	 * Age of the face's person on the photo's taken date (Feature 128, FR-128-08).
	 */
	private function ageOf(Face $face, Photo $photo, ?User $user, bool $is_age_enabled, bool $is_supporter): ?PersonAgeResource
	{
		$person = $face->person;
		if ($person === null) {
			return null;
		}

		return PersonAgeResource::forPerson($person, $photo->taken_at, PersonalDataVisibility::canSeeAge($user, $person, $is_age_enabled, $is_supporter));
	}
}
