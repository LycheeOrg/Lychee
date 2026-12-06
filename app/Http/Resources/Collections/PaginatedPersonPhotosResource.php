<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Http\Resources\Collections;

use App\Http\Resources\Models\PersonAgeResource;
use App\Models\Person;
use App\Models\Photo;
use Illuminate\Pagination\LengthAwarePaginator;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Photos of a person, with the person's age on each dated photo (Feature 128, FR-128-09).
 */
#[TypeScript()]
class PaginatedPersonPhotosResource extends PaginatedPhotosResource
{
	/**
	 * Photo id → age of the person on that photo's taken date; only photos with an age.
	 *
	 * @var array<string,PersonAgeResource>
	 */
	#[LiteralTypeScriptType('Record<string, App.Http.Resources.Models.PersonAgeResource>')]
	public array $person_ages = [];

	/**
	 * @param LengthAwarePaginator<int,Photo> $paginated_photos
	 * @param Person                          $person           the person whose photos are listed
	 * @param bool                            $can_see_age      result of {@see \App\Actions\Person\PersonalDataVisibility::canSeeAge()}
	 */
	public function __construct(LengthAwarePaginator $paginated_photos, Person $person, bool $can_see_age)
	{
		parent::__construct(paginated_photos: $paginated_photos, album_id: null, photo_timeline: null);

		foreach ($paginated_photos->items() as $photo) {
			$age = PersonAgeResource::forPerson($person, $photo->taken_at, $can_see_age);
			if ($age !== null) {
				$this->person_ages[$photo->id] = $age;
			}
		}
	}
}
