<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Http\Resources\Models;

use App\Actions\Person\BirthdateFormat;
use App\Actions\Person\PersonalDataVisibility;
use App\Models\Person;
use App\Policies\AiVisionPolicy;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript()]
class PersonResource extends Data
{
	public string $id;
	public string $name;
	public ?int $user_id;
	public bool $is_searchable;
	public ?string $representative_face_id;
	public int $face_count;
	public int $photo_count;
	public ?string $representative_crop_url;
	/** `YYYY` or `YYYY-MM-DD`; null when unset or not visible to the viewer (Feature 128, FR-128-05). */
	public ?string $birthdate;
	public bool $is_birthdate_hidden;
	public bool $is_age_hidden;
	/** Age today; null when not visible to the viewer or no birthdate (FR-128-06, FR-128-10). */
	public ?PersonAgeResource $current_age;
	public bool $can_edit_birthdate;

	public function __construct(Person $person)
	{
		$this->id = $person->id;
		$this->name = $person->name;
		$this->user_id = $person->user_id;
		$this->is_searchable = $person->is_searchable;
		$this->representative_face_id = $person->representative_face_id;
		$this->face_count = $person->face_count;
		$this->photo_count = $person->photo_count;
		$this->setBirthdateFields($person);

		// Representative crop: prefer the explicitly pinned face's crop,
		// fall back to the highest-confidence non-dismissed face with a crop.
		$crop_token = null;
		if ($person->representative_face_id !== null) {
			$crop_token = $person->faces()
				->where('id', '=', $person->representative_face_id)
				->whereNotNull('crop_token')
				->value('crop_token');
		}

		if ($crop_token === null) {
			$crop_token = $person->faces()
				->notDismissed()
				->whereNotNull('crop_token')
				->orderByDesc('confidence')
				->value('crop_token');
		}

		if ($crop_token !== null) {
			$this->representative_crop_url = 'uploads/faces/' . substr($crop_token, 0, 2) . '/' . substr($crop_token, 2, 2) . '/' . $crop_token . '.jpg';
		} else {
			$this->representative_crop_url = null;
		}
	}

	/**
	 * Birthdate, ages and edit right as the viewer may see them (Feature 128, ADR-128-01).
	 */
	private function setBirthdateFields(Person $person): void
	{
		$user = Auth::user();
		$configs = request()->configs();
		// Supporter Edition feature (FR-128-17): without it, nothing is sent and nothing can be edited.
		$is_supporter = request()->verify()->is_supporter();
		$can_see_birthdate = PersonalDataVisibility::canSeeBirthdate($user, $person, $configs->getValueAsBool('ai_vision_face_birthdate_display_enabled'), $is_supporter);
		$can_see_age = PersonalDataVisibility::canSeeAge($user, $person, $configs->getValueAsBool('ai_vision_face_age_display_enabled'), $is_supporter);

		$this->birthdate = $can_see_birthdate && $person->birthdate !== null ? BirthdateFormat::format($person->birthdate, $person->is_birthdate_year_only) : null;
		$this->is_birthdate_hidden = $person->is_birthdate_hidden;
		$this->is_age_hidden = $person->is_age_hidden;
		$this->current_age = PersonAgeResource::forPerson($person, Carbon::today(), $can_see_age);
		$this->can_edit_birthdate = $is_supporter && Gate::check(AiVisionPolicy::CAN_EDIT_PERSON_BIRTHDATE, [Person::class, $person]);
	}

	public static function fromModel(Person $person): self
	{
		return new self($person);
	}
}
