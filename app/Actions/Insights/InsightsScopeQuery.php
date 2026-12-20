<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Insights;

use App\DTO\Insights\InsightsScope;
use App\Models\Scopes\NotTrashedScope;
use App\Policies\AlbumQueryPolicy;
use App\Services\RejectedPhotosScope;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Applies an Insights scope to queries (Feature 085, FR-085-04, FR-085-16).
 *
 * Owner scope filters `owner_id`; album scope keeps the photos linked to an
 * album of the tree (`EXISTS`, so a photo in two sub-albums counts once)
 * and the albums of the tree. The public scope keeps the validated photos
 * with a public link and the public albums (Feature 135, FR-135-03).
 */
final class InsightsScopeQuery
{
	/**
	 * @param Builder $query a query over `photos` (or joined to it as `photos`)
	 */
	public static function photos(Builder $query, InsightsScope $scope): Builder
	{
		// Photos waiting in the trash are not counted (Feature 119, FR-119-03).
		NotTrashedScope::exclude($query, 'photos.id');
		if ($scope->isPublic()) {
			return $query
				->where('photos.is_validated', '=', true)
				->whereExists(fn (Builder $exists): \Illuminate\Database\Query\Builder => self::publicLinks($exists
					->select(DB::raw(1))
					->from('photo_album')
					->whereColumn('photo_album.photo_id', '=', 'photos.id')));
		}
		if ($scope->isAlbum()) {
			return $query->whereExists(fn (Builder $exists) => $exists
				->select(DB::raw(1))
				->from('photo_album as scope_photo_album')
				->join('albums as scope_albums', 'scope_albums.id', '=', 'scope_photo_album.album_id')
				->whereColumn('scope_photo_album.photo_id', '=', 'photos.id')
				->whereBetween('scope_albums._lft', [$scope->album_left, $scope->album_right]));
		}

		return $scope->owner_id === null ? $query : $query->where('photos.owner_id', '=', $scope->owner_id);
	}

	/**
	 * IDs of the photos of an album or public scope, ascending, in pages of
	 * at most `$chunk` (Feature 108, NFR-108-01; Feature 135, NFR-135-03).
	 *
	 * Each page is an ordered range over `photo_album.photo_id`. In album
	 * scope the link's album is tested by a correlated scalar subquery on its
	 * primary key, which the planner runs per link instead of turning it into
	 * a semi-join that it materialises and sorts again for every page: every
	 * query binds three values whatever the size of the tree. In public scope
	 * the link must be public and its photo validated. A photo linked to
	 * several albums of the scope appears once: duplicates inside a page are
	 * dropped and the next page starts after the page's last ID.
	 *
	 * @return \Generator<int,string[]>
	 */
	public static function photoIdPages(InsightsScope $scope, int $chunk): \Generator
	{
		$last = '';
		do {
			$page = self::scopeLinks($scope)
				->where('photo_album.photo_id', '>', $last)
				->orderBy('photo_album.photo_id')
				->limit($chunk)
				->pluck('photo_album.photo_id')
				->all();
			$last = $page[count($page) - 1] ?? $last;

			yield array_values(array_unique($page));
		} while (count($page) === $chunk);
	}

	/**
	 * Album–photo links of the scope on a query over `photo_album` joined to
	 * `photos` and `albums`: the links to an album of the tree in album
	 * scope, the public links of validated photos in public scope, the links
	 * of the scope's photos otherwise.
	 */
	public static function albumLinks(Builder $query, InsightsScope $scope): Builder
	{
		if ($scope->isPublic()) {
			return self::publicLinks(NotTrashedScope::exclude($query, 'photos.id')->where('photos.is_validated', '=', true));
		}

		return $scope->isAlbum()
			? $query->whereBetween('albums._lft', [$scope->album_left, $scope->album_right])
			: self::photos($query, $scope);
	}

	/**
	 * Keeps the public links of a query over `photo_album` (not aliased):
	 * links to a public album (`publicAlbumIds()`) that are not a reject
	 * hidden from guests (Feature 129, ADR-129-03).
	 */
	public static function publicLinks(Builder $query): Builder
	{
		$query->whereIn('photo_album.album_id', self::publicAlbumIds());
		resolve(RejectedPhotosScope::class)->apply($query, null);

		return $query;
	}

	/**
	 * IDs of the albums a guest can browse with no sensitive album on the way
	 * (Feature 135, FR-135-03): every album from the root to it, itself
	 * included, carries a public permission that requires no link and no
	 * password (unlocked albums do not count), and none is sensitive.
	 */
	public static function publicAlbumIds(): Builder
	{
		$policy = resolve(AlbumQueryPolicy::class);

		return DB::table('albums')
			->select('albums.id')
			->whereNotExists(fn (Builder $unreachable) => $policy->appendUnreachableAlbumsCondition($unreachable, null, null, null, []))
			->whereNotExists(fn (Builder $sensitive) => $policy->appendRecursiveSensitiveAlbumsCondition($sensitive, null, null));
	}

	/**
	 * Links over `photo_album` of an album or public scope, trashed photos
	 * left out (Feature 119, FR-119-03: a trashed photo linked again stays
	 * hidden until the purge). In public scope the query is joined to
	 * `photos`.
	 */
	public static function scopeLinks(InsightsScope $scope): Builder
	{
		$links = NotTrashedScope::exclude(DB::table('photo_album'), 'photo_album.photo_id');
		if ($scope->isPublic()) {
			return self::publicLinks($links
				->join('photos', 'photos.id', '=', 'photo_album.photo_id')
				->where('photos.is_validated', '=', true));
		}

		$album_left = DB::table('albums as scope_albums')
			->select('scope_albums._lft')
			->whereColumn('scope_albums.id', '=', 'photo_album.album_id');

		return $links->whereBetween(DB::raw('(' . $album_left->toSql() . ')'), [$scope->album_left, $scope->album_right]);
	}

	/**
	 * @param Builder $query a query over `albums` joined to `base_albums`
	 */
	public static function albums(Builder $query, InsightsScope $scope): Builder
	{
		if ($scope->isPublic()) {
			return $query->whereIn('albums.id', self::publicAlbumIds());
		}
		if ($scope->isAlbum()) {
			return $query->whereBetween('albums._lft', [$scope->album_left, $scope->album_right]);
		}

		return $scope->owner_id === null ? $query : $query->where('base_albums.owner_id', '=', $scope->owner_id);
	}
}
