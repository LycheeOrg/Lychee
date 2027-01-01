<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2027 LycheeOrg.
 */

namespace App\Actions\Search;

use App\Actions\Search\Strategies\ColourStrategy;
use App\Actions\Search\Strategies\CullingValueStrategy;
use App\Actions\Search\Strategies\DateStrategy;
use App\Actions\Search\Strategies\FieldLikeStrategy;
use App\Actions\Search\Strategies\PlainTextStrategy;
use App\Actions\Search\Strategies\RatingStrategy;
use App\Actions\Search\Strategies\RatioStrategy;
use App\Actions\Search\Strategies\TagStrategy;
use App\Actions\Search\Strategies\TypeStrategy;
use App\Contracts\Exceptions\InternalLycheeException;
use App\Contracts\Search\PhotoSearchTokenStrategy;
use App\DTO\PhotoSortingCriterion;
use App\DTO\Search\SearchToken;
use App\Enum\ColourLabel;
use App\Enum\CullStatus;
use App\Enum\SearchModifier;
use App\Models\Album;
use App\Models\Extensions\SortingDecorator;
use App\Models\Photo;
use App\Models\User;
use App\Policies\AlbumPolicy;
use App\Policies\PhotoQueryPolicy;
use App\Repositories\ConfigManager;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;

class PhotoSearch
{
	public function __construct(
		private readonly ConfigManager $config_manager,
		protected PhotoQueryPolicy $photo_query_policy,
	) {
	}

	/**
	 * Apply search directly.
	 *
	 * @param array<int,SearchToken> $tokens
	 *
	 * @return Collection<int,Photo> photos
	 *
	 * @throws InternalLycheeException
	 */
	public function query(array $tokens): Collection
	{
		$query = $this->sqlQuery($tokens);
		$sorting = PhotoSortingCriterion::createDefault();

		return new SortingDecorator($query)
			->orderBy($sorting->column, $sorting->order)->get();
	}

	/**
	 * Create the query manually.
	 *
	 * @param array<int,SearchToken> $tokens         parsed search tokens from {@link SearchTokenParser}
	 * @param Album|null             $album          optional top album used as a search base
	 * @param bool                   $with_relations whether to eager-load the six relations v2's `PhotoResource`
	 *                                               needs; the v3 Struct-of-Arrays tiers (Feature 069) project
	 *                                               flat columns via `toBase()` and must not hydrate anything.
	 *                                               Defaults to `true`, so v2's behaviour is unchanged.
	 *
	 * @return Builder<Photo>
	 */
	public function sqlQuery(array $tokens, ?Album $album = null, bool $with_relations = true): Builder
	{
		$user = Auth::user();
		$unlocked_album_ids = AlbumPolicy::getUnlockedAlbumIDs();

		$base_query = $with_relations
			? Photo::query()->with(['albums', 'statistics', 'size_variants', 'palette', 'tags', 'rating'])
			: Photo::query();

		$query = $this->photo_query_policy->applySearchabilityFilter(
			query: $base_query,
			user: $user,
			unlocked_album_ids: $unlocked_album_ids,
			origin: $album,
			include_nsfw: !$this->config_manager->getValueAsBool('hide_nsfw_in_search')
		);

		$strategies = $this->buildStrategyRegistry($user);

		foreach ($tokens as $token) {
			// No strategy: the viewer is not shown the token's field, so the token is ignored.
			($strategies[$token->modifier->value ?? ''] ?? null)?->apply($query, $token);
		}

		return $query;
	}

	/**
	 * Build the map from modifier value (or empty string for plain text) to a strategy instance.
	 *
	 * A field the viewer is not shown is not searched, as the photo responses hide it: guests
	 * get a blank title under `file_name_hidden`, the decoded location needs `location_show`
	 * (and `location_show_public` for guests), the camera data needs `display_exif_data`.
	 * Its modifier is left out, so its tokens are ignored, and plain text leaves its column out.
	 *
	 * @return array<string, PhotoSearchTokenStrategy>
	 */
	private function buildStrategyRegistry(?User $user): array
	{
		$is_guest = $user === null;
		$is_title_shown = !$is_guest || !$this->config_manager->getValueAsBool('file_name_hidden');
		$is_location_shown = $this->config_manager->getValueAsBool('location_show') &&
			(!$is_guest || $this->config_manager->getValueAsBool('location_show_public'));
		$is_exif_shown = $this->config_manager->getValueAsBool('display_exif_data');

		$plain_text_columns = array_keys(array_filter([
			'title' => $is_title_shown,
			'description' => true,
			'location' => $is_location_shown,
			'model' => $is_exif_shown,
		]));

		$is_shown = [
			SearchModifier::TITLE->value => $is_title_shown,
			SearchModifier::LOCATION->value => $is_location_shown,
			SearchModifier::MAKE->value => $is_exif_shown,
			SearchModifier::MODEL->value => $is_exif_shown,
			SearchModifier::LENS->value => $is_exif_shown,
			SearchModifier::APERTURE->value => $is_exif_shown,
			SearchModifier::ISO->value => $is_exif_shown,
			SearchModifier::SHUTTER->value => $is_exif_shown,
			SearchModifier::FOCAL->value => $is_exif_shown,
		];

		$strategies = [
			'' => new PlainTextStrategy($plain_text_columns),
			SearchModifier::TAG->value => new TagStrategy(),
			SearchModifier::DATE->value => new DateStrategy(),
			SearchModifier::TYPE->value => new TypeStrategy(),
			SearchModifier::RATIO->value => new RatioStrategy(),
			SearchModifier::COLOR->value => new ColourStrategy($this->config_manager),
			SearchModifier::COLOUR->value => new ColourStrategy($this->config_manager),
			SearchModifier::MAKE->value => new FieldLikeStrategy('make'),
			SearchModifier::LENS->value => new FieldLikeStrategy('lens'),
			SearchModifier::APERTURE->value => new FieldLikeStrategy('aperture'),
			SearchModifier::ISO->value => new FieldLikeStrategy('iso'),
			SearchModifier::SHUTTER->value => new FieldLikeStrategy('shutter'),
			SearchModifier::FOCAL->value => new FieldLikeStrategy('focal'),
			SearchModifier::TITLE->value => new FieldLikeStrategy('title'),
			SearchModifier::DESCRIPTION->value => new FieldLikeStrategy('description'),
			SearchModifier::LOCATION->value => new FieldLikeStrategy('location'),
			SearchModifier::MODEL->value => new FieldLikeStrategy('model'),
			SearchModifier::RATING->value => new RatingStrategy(),
			// Feature 129, FR-129-17: on every edition (Q-129-28).
			SearchModifier::LABEL->value => new CullingValueStrategy('colour_label', ColourLabel::tryFrom(...)),
			SearchModifier::CULL->value => new CullingValueStrategy('cull_status', CullStatus::fromToken(...)),
		];

		return array_filter($strategies, fn (string $modifier): bool => $is_shown[$modifier] ?? true, ARRAY_FILTER_USE_KEY);
	}
}
