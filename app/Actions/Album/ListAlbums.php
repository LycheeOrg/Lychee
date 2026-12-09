<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Album;

use App\DTO\AlbumSortingCriterion;
use App\Models\Album;
use App\Models\Extensions\SortingDecorator;
use App\Models\User;
use App\Policies\AlbumPolicy;
use App\Policies\AlbumQueryPolicy;
use App\Services\ThumbProtection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Kalnoy\Nestedset\Contracts\NestedSetCollection;

/**
 * @phpstan-type TAlbumSaved array{id:string|null,title:string,original:string,short_title:string,thumb:string}
 */
class ListAlbums
{
	public function __construct(
		protected readonly AlbumQueryPolicy $album_query_policy,
		protected readonly ThumbProtection $thumb_protection,
	) {
	}

	private const SHORTEN_BY = 80;

	/**
	 * @param Collection<int,Album> $albums_filtering albums whose subtrees are left out
	 * @param bool                  $editable_only    restrict to albums the user may edit, i.e. valid move/copy/merge targets
	 *
	 * @return TAlbumSaved[]
	 */
	public function do(Collection $albums_filtering, ?string $parent_id, ?int $owner_id = null, bool $editable_only = false): array
	{
		/** @var ?User $user */
		$user = Auth::user();
		$unlocked_album_ids = AlbumPolicy::getUnlockedAlbumIDs();

		$unfiltered = $this->album_query_policy->applyReachabilityFilter(
			// We remove all sub albums
			// Otherwise it would create cyclic dependency
			Album::query()
				->when($owner_id !== null,
					fn ($q) => $q->where('owner_id', '=', $owner_id))
				->when($albums_filtering->count() > 0,
					function ($q) use ($albums_filtering) {
						$albums_filtering->each(
							fn ($a) => $q->whereNot(fn ($q1) => $q1->where('_lft', '>=', $a->_lft)->where('_rgt', '<=', $a->_rgt))
						);

						return $q;
					}),
			$user,
			$unlocked_album_ids
		);
		if ($editable_only) {
			$this->album_query_policy->appendEditableCondition($unfiltered, $user);
		}
		$sorting = AlbumSortingCriterion::createDefault();
		$query = new SortingDecorator($unfiltered)
			->orderBy($sorting->column, $sorting->order);

		$fetched = $query->get();
		// One decision for every cover of the list (Feature 121, FR-121-08 C2).
		$this->thumb_protection->decideForAlbums($user, $fetched);
		/** @var NestedSetCollection<Album> $albums */
		/** @phpstan-ignore varTag.nativeType (False positive, NestedSetCollection requires Eloquent Collection) */
		$albums = $fetched;
		/** @var NestedSetCollection<Album> $tree */
		$tree = $albums->toTree(null);

		$flat_tree = $this->flatten($tree);

		// Prepend with the possibility to move to root if parent is not already root.
		if ($parent_id !== null) {
			array_unshift(
				$flat_tree,
				[
					'id' => null,
					'title' => __('gallery.root'),
					'original' => __('gallery.root'),
					'short_title' => __('gallery.root'),
					'thumb' => URL::asset('img/no_images.svg'),
				]
			);
		}

		return $flat_tree;
	}

	/**
	 * Flatten the tree and create bread crumb paths.
	 *
	 * @param NestedSetCollection<Album>|Collection<int,Album> $collection
	 * @param string                                           $prefix
	 *
	 * @return TAlbumSaved[]
	 */
	private function flatten($collection, string $prefix = ''): array
	{
		/** @var TAlbumSaved[] $flat_array */
		$flat_array = [];
		foreach ($collection as $node) {
			$title = $prefix . ($prefix !== '' ? '/' : '') . $node->title;
			$short_title = $this->shorten($title);
			$flat_array[] = [
				'id' => $node->id,
				'title' => $title,
				'original' => $node->title,
				'short_title' => $short_title,
				'thumb' => $node->thumb->thumbUrl ?? URL::asset('img/no_images.svg'),
			];
			if ($node->children !== null) {
				$flat_array = array_merge($flat_array, $this->flatten($node->children, $title));
				unset($node->children);
			}
		}

		return $flat_array;
	}

	/**
	 * shorten the title to reach a targetted length.
	 *
	 * @param string $title to shorten
	 *
	 * @return string short version with elipsis
	 */
	private function shorten(string $title): string
	{
		$len = strlen($title);

		if ($len <= self::SHORTEN_BY) {
			return $title;
		}
		/** @var Collection<int,string> $title_split */
		$title_split = collect(explode('/', $title));
		$last_elem = $title_split->last();
		$len_last_elem = strlen($last_elem);

		$num_chunks = $title_split->count() - 1;

		if ($num_chunks === 0) {
			return Str::limit($last_elem, self::SHORTEN_BY, '…');
		}

		$title_split = $title_split->take($num_chunks);
		$title_lengths = $title_split->map(fn ($v): int => strlen($v));

		// find best target length.

		$len_to_reduce = self::SHORTEN_BY - $len_last_elem - 2 * $num_chunks;
		$unit_target_len = (int) ceil($len_to_reduce / $num_chunks);

		do {
			$unit_target_len--;
			$title_lengths = $title_lengths->map(fn ($v) => $v <= $unit_target_len ? $v : $unit_target_len + 1);
			$resulting_len = $title_lengths->sum();
		} while ($len_to_reduce < $resulting_len);

		$title_split = $title_split->map(fn ($v) => Str::limit($v, $unit_target_len > 0 ? $unit_target_len : 0, '…'));

		return implode('/', $title_split->all()) . '/' . $last_elem;
	}
}