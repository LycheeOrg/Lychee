<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Http\Controllers\AiVision;

use App\Actions\Person\PersonalDataVisibility;
use App\Http\Requests\Person\ShowPersonRequest;
use App\Http\Resources\Collections\PaginatedPersonPhotosResource;
use App\Models\Photo;
use App\Models\User;
use App\Policies\AlbumPolicy;
use App\Policies\PhotoQueryPolicy;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Controller for listing photos containing faces of a given Person.
 *
 * GET /Person/{id}/photos
 */
class PersonPhotosController extends Controller
{
	/**
	 * Return paginated photos that contain at least one face for the given person.
	 *
	 * Access to the person itself is checked by {@link ShowPersonRequest}
	 * (non-searchable persons are only visible to their linked user and admins).
	 * The photos are then restricted to those the current user may search,
	 * exactly like any other cross-album photo listing.
	 * Each dated photo carries the person's age on it, when the viewer may see it (Feature 128, FR-128-09).
	 *
	 * @return PaginatedPersonPhotosResource
	 */
	public function index(ShowPersonRequest $request, PhotoQueryPolicy $photo_query_policy): PaginatedPersonPhotosResource
	{
		/** @var User|null $user */
		$user = Auth::user();

		$person_photo_ids = DB::table('faces')
			->select('faces.photo_id')
			->where('faces.person_id', '=', $request->person->id);

		// Keep the access-control joins inside a sub-query so that a photo in
		// several albums is not listed several times.
		$searchable_photo_ids = $photo_query_policy->applySearchabilityFilter(
			query: Photo::query()->select('photos.id'),
			user: $user,
			unlocked_album_ids: AlbumPolicy::getUnlockedAlbumIDs(),
		);

		$paginated = Photo::query()
			->whereIn('photos.id', $person_photo_ids)
			->whereIn('photos.id', $searchable_photo_ids)
			->with(['size_variants', 'tags', 'palette', 'statistics', 'rating'])
			->orderBy('photos.taken_at', 'desc')
			->paginate(50);

		$display_age_enabled = $request->configs()->getValueAsBool('ai_vision_face_age_display_enabled');

		return new PaginatedPersonPhotosResource(
			paginated_photos: $paginated,
			person: $request->person,
			can_see_age: PersonalDataVisibility::canSeeAge($user, $request->person, $display_age_enabled, $request->verify()->is_supporter()),
		);
	}
}
