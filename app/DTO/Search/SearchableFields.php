<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\DTO\Search;

use App\Enum\SearchModifier;
use App\Models\User;
use App\Repositories\ConfigManager;

/**
 * The photo fields one viewer may search: the search compares a term only
 * with what the photo responses show this viewer.
 *
 * - `title`: guests receive a blank title while `file_name_hidden` is on
 *   ({@see \App\Http\Resources\Models\PhotoResource}).
 * - `location`: the decoded location needs `location_show`, and for guests
 *   `location_show_public` ({@see \App\Actions\Photo\StructOfArrays\QueryPhotoDetails}).
 * - `exif`: make, model, lens, aperture, ISO, shutter and focal length need
 *   `display_exif_data`.
 */
readonly class SearchableFields
{
	public function __construct(
		public bool $title,
		public bool $location,
		public bool $exif,
	) {
	}

	public static function for(ConfigManager $config_manager, ?User $user): self
	{
		$is_guest = $user === null;

		return new self(
			title: !$is_guest || !$config_manager->getValueAsBool('file_name_hidden'),
			location: $config_manager->getValueAsBool('location_show') && (!$is_guest || $config_manager->getValueAsBool('location_show_public')),
			exif: $config_manager->getValueAsBool('display_exif_data'),
		);
	}

	/**
	 * Whether the field of this modifier is shown to the viewer.
	 */
	public function isShown(SearchModifier $modifier): bool
	{
		return match ($modifier) {
			SearchModifier::TITLE => $this->title,
			SearchModifier::LOCATION => $this->location,
			SearchModifier::MAKE, SearchModifier::MODEL, SearchModifier::LENS, SearchModifier::APERTURE,
			SearchModifier::ISO, SearchModifier::SHUTTER, SearchModifier::FOCAL => $this->exif,
			default => true,
		};
	}

	/**
	 * The photo columns a plain-text term is compared with (the tags come on top).
	 *
	 * @return list<string>
	 */
	public function plainTextColumns(): array
	{
		return array_keys(array_filter([
			'title' => $this->title,
			'description' => true,
			'location' => $this->location,
			'model' => $this->exif,
		]));
	}
}
