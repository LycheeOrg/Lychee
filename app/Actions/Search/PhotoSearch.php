<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Search;

use App\Actions\Search\Strategies\ColourStrategy;
use App\Actions\Search\Strategies\CullingValueStrategy;
use App\Actions\Search\Strategies\DateStrategy;
use App\Actions\Search\Strategies\FieldLikeStrategy;
use App\Actions\Search\Strategies\HiddenFieldStrategy;
use App\Actions\Search\Strategies\PlainTextStrategy;
use App\Actions\Search\Strategies\RatingStrategy;
use App\Actions\Search\Strategies\RatioStrategy;
use App\Actions\Search\Strategies\TagStrategy;
use App\Actions\Search\Strategies\TypeStrategy;
use App\Contracts\Exceptions\InternalLycheeException;
use App\Contracts\Search\PhotoSearchTokenStrategy;
use App\DTO\PhotoSortingCriterion;
use App\DTO\Search\SearchableFields;
use App\DTO\Search\SearchToken;
use App\Enum\ColourLabel;
use App\Enum\CullStatus;
use App\Enum\SearchModifier;
use App\Models\Album;
use App\Models\Extensions\SortingDecorator;
use App\Models\Photo;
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

		$strategies = $this->buildStrategyRegistry(SearchableFields::for($this->config_manager, $user));

		foreach ($tokens as $token) {
			$strategy = $strategies[$token->modifier->value ?? ''] ?? $strategies[''];
			$strategy->apply($query, $token);
		}

		return $query;
	}

	/**
	 * Build the map from modifier value (or empty string for plain text) to a strategy instance.
	 * A field the viewer is not shown is not compared with the search terms.
	 *
	 * @return array<string, PhotoSearchTokenStrategy>
	 */
	private function buildStrategyRegistry(SearchableFields $fields): array
	{
		return [
			'' => new PlainTextStrategy($fields->plainTextColumns()),
			SearchModifier::TAG->value => new TagStrategy(),
			SearchModifier::DATE->value => new DateStrategy(),
			SearchModifier::TYPE->value => new TypeStrategy(),
			SearchModifier::RATIO->value => new RatioStrategy(),
			SearchModifier::COLOR->value => new ColourStrategy($this->config_manager),
			SearchModifier::COLOUR->value => new ColourStrategy($this->config_manager),
			SearchModifier::MAKE->value => $this->fieldLike('make', $fields->exif),
			SearchModifier::LENS->value => $this->fieldLike('lens', $fields->exif),
			SearchModifier::APERTURE->value => $this->fieldLike('aperture', $fields->exif),
			SearchModifier::ISO->value => $this->fieldLike('iso', $fields->exif),
			SearchModifier::SHUTTER->value => $this->fieldLike('shutter', $fields->exif),
			SearchModifier::FOCAL->value => $this->fieldLike('focal', $fields->exif),
			SearchModifier::TITLE->value => $this->fieldLike('title', $fields->title),
			SearchModifier::DESCRIPTION->value => new FieldLikeStrategy('description'),
			SearchModifier::LOCATION->value => $this->fieldLike('location', $fields->location),
			SearchModifier::MODEL->value => $this->fieldLike('model', $fields->exif),
			SearchModifier::RATING->value => new RatingStrategy(),
			// Feature 129, FR-129-17: on every edition (Q-129-28).
			SearchModifier::LABEL->value => new CullingValueStrategy('colour_label', ColourLabel::tryFrom(...)),
			SearchModifier::CULL->value => new CullingValueStrategy('cull_status', CullStatus::fromToken(...)),
		];
	}

	private function fieldLike(string $column, bool $is_shown): PhotoSearchTokenStrategy
	{
		return $is_shown ? new FieldLikeStrategy($column) : new HiddenFieldStrategy();
	}
}
