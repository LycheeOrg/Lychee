<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Albums;

use App\Constants\PhotoAlbum as PA;
use App\Contracts\Models\AbstractAlbum;
use App\Enum\FlowStrategy;
use App\Exceptions\ConfigurationKeyMissingException;
use App\Exceptions\InvalidAlbumException;
use App\Exceptions\UnexpectedException;
use App\Factories\AlbumFactory;
use App\Models\Album;
use App\Models\Builders\AlbumBuilder;
use App\Policies\AlbumPolicy;
use App\Policies\AlbumQueryPolicy;
use App\Repositories\ConfigManager;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

final class Flow
{
	public function __construct(
		private readonly AlbumQueryPolicy $album_query_policy,
		private readonly AlbumFactory $album_factory,
		private readonly ConfigManager $config_manager,
	) {
	}

	/**
	 * Returns a query builder for albums with published_at not null, ordered by published_at desc.
	 *
	 * @param bool $with_relations whether to eager-load covers/statistics/photos for full v2
	 *                             hydration (`true`, the default, preserves this method's original
	 *                             behaviour byte-for-byte) or skip them entirely for a lean,
	 *                             album-level-only query (`false`, used by the v3 SoA listing tier,
	 *                             Feature 068/FR-068-01)
	 *
	 * @return AlbumBuilder<Album>
	 */
	public function do(bool $with_relations = true): AlbumBuilder
	{
		$user = Auth::user();
		$unlocked_album_ids = AlbumPolicy::getUnlockedAlbumIDs();

		$flow_base = $this->config_manager->getValueAsString('flow_base');
		$flow_base = $flow_base === '' ? null : $flow_base;

		/** @var Album|null $base */
		$base = $this->getBase($flow_base);
		$base_query = $this->getQuery($base, $with_relations);

		// Without a base every NSFW ancestor counts, which the stored flag
		// answers; below a base, NSFW albums at or above it do not count
		// (FR-103-12). When shown, items are blurred by the same stored flag.
		$hide_nsfw = $this->config_manager->getValueAsBool('hide_nsfw_in_flow');
		$base_query
			->when($hide_nsfw && !$base instanceof Album, fn ($q) => $q->where('albums.is_recursive_nsfw', '=', false))
			->when($hide_nsfw && $base instanceof Album, fn ($q) => $q->whereNotExists(fn ($q): Builder => $this->album_query_policy->appendRecursiveSensitiveAlbumsCondition($q, $base->_lft, $base->_rgt)));

		// Apply the security policy to the query.
		$include_sub_albums = $this->config_manager->getValueAsBool('flow_include_sub_albums');
		if ($include_sub_albums) {
			// Now we restrict the query to only the browsable albums.
			$query = $this->album_query_policy->applyBrowsabilityFilter($base_query, $user, $unlocked_album_ids, $base?->_lft, $base?->_rgt);
		} else {
			// We could also use browsable filter here, but reachability filter is faster.
			$query = $this->album_query_policy->applyReachabilityFilter($base_query, $user, $unlocked_album_ids);
		}

		$flow_strategy = $this->config_manager->getValueAsEnum('flow_strategy', FlowStrategy::class) ?? FlowStrategy::AUTO;
		$order_by = match ($flow_strategy) {
			FlowStrategy::AUTO => 'pc_base_album.created_at',
			FlowStrategy::OPT_IN => 'pc_base_album.published_at',
		};
		$query = $query->orderByDesc($order_by);

		return $query;
	}

	private function getBase(string|null $flow_base): Album|null
	{
		if ($flow_base === null || $flow_base === '') {
			return null;
		}

		$base = $this->album_factory->findNullalbleAbstractAlbumOrFail($flow_base, false);
		if ($base instanceof AbstractAlbum && !$base instanceof Album) {
			// @codeCoverageIgnoreStart
			throw new InvalidAlbumException('Flow base must be null or an Album, got: ' . $base::class);
			// @codeCoverageIgnoreEnd
		}

		return $base;
	}

	/**
	 * Create the query for the flow.
	 *
	 * @return AlbumBuilder<Album>
	 *
	 * @throws ConfigurationKeyMissingException
	 * @throws UnexpectedException
	 */
	private function getQuery(Album|null $base, bool $with_relations): AlbumBuilder
	{
		$include_sub_albums = $this->config_manager->getValueAsBool('flow_include_sub_albums');
		$includes_photos_children = $this->config_manager->getValueAsBool('flow_include_photos_from_children');
		$flow_strategy = $this->config_manager->getValueAsEnum('flow_strategy', FlowStrategy::class);

		$base_query = Album::query();
		if ($with_relations) {
			$base_query->with([
				'cover', 'cover.size_variants',
				'max_privilege_cover', 'max_privilege_cover.size_variants',
				'min_privilege_cover', 'min_privilege_cover.size_variants',
				'statistics',
				'photos',
				'photos.statistics', 'photos.size_variants', 'photos.palette', 'photos.tags', 'photos.rating', 'photos.faces', 'photos.faces.person', ]);
		}

		// Only join what we need for ordering.
		$base_query->joinSub(DB::table('base_albums')->select(['id', 'created_at', 'published_at']), 'pc_base_album', 'pc_base_album.id', '=', 'albums.id', 'left');

		$base_query
			// Only exclude the albums without photos if we do not want photos from children.
			->when(!$includes_photos_children, fn ($q) => $q->whereExists(fn ($q) => $q->select(DB::raw(1))->from(PA::PHOTO_ALBUM)->whereColumn(PA::ALBUM_ID, '=', 'albums.id')))
			->when(!$base instanceof Album && $include_sub_albums === false, fn ($q) => $q->whereIsRoot())
			->when($base instanceof Album && $include_sub_albums === false, fn ($q) => $q->where('parent_id', '=', $base->id))
			->when($base instanceof Album && $include_sub_albums === true, fn ($q) => $q->where('_lft', '>', $base->_lft)->where('_rgt', '<', $base->_rgt))
			// The condition base === null + sub albums means that there are no restrictions AT ALL.
			// This is why it is not included in the query.
			->when($flow_strategy === FlowStrategy::OPT_IN, fn ($q) => $q->whereNotNull('pc_base_album.published_at'));

		return $base_query;
	}
}
