<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Tag;

use App\Events\AlbumTagsChanged;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * A dummy implementation would just tranfer all the pictures from one tag to another,
 * and then delete the source tag.
 *
 * This is unfortunately not that simple: if User A has tagged photos with `car` and User B has also tagged photos with `car`,
 * we should not touch the tag `car` if user B wants to merge it with another tag.
 *
 * For this we first figure out which are the photos which belongs to current user and the source tag.
 * We check if those pictures also have the destination tag also attached (avoid duplication).
 * Then we insert the missing tag-photo relationships.
 *
 * Finally we delete relationships between the source tag and the photos from the current user.
 *
 * If the source tag has no more relationships, we delete it.
 */
class MergeTag
{
	use TagCleanupTrait;

	public function do(Tag $source, Tag $into): void
	{
		/** @var User $user */
		$user = Auth::user();

		// No-op safeguard: merging a tag into itself would otherwise remove all pivot links
		// This is not necessary in theory because we validate this at the request level.
		// But better safe than sorry.
		if ($source->id === $into->id) {
			return;
		}

		$this->handlePhotos($source, $into, $user);
		$this->handleTagAlbums($source, $into, $user);
		$this->handleAlbums($source, $into, $user);

		// Cleanup unused tags after merging
		// This will remove the source tag if it has no more relationships.
		$this->cleanupUnusedTags();
	}

	/**
	 * Given a source tag and a destination tag, this method will transfer all photos
	 * from the source tag to the destination tag.
	 *
	 * @param Tag  $source
	 * @param Tag  $into
	 * @param User $user
	 *
	 * @return void
	 */
	private function handlePhotos(Tag $source, Tag $into, User $user): void
	{
		// We filter here the photos owned by the user.
		$source_photo_ids = DB::table('photos_tags')
			->where('tag_id', $source->id)
			->when(
				$user->may_administrate === false,
				fn ($q) => $q
					->whereExists(fn (Builder $query) => $query->select(DB::raw(1))
							->from('photos')
							->whereColumn('photos.id', 'photos_tags.photo_id')
							->where('photos.owner_id', $user->id)
					)
			)
			->select('photo_id')
			->pluck('photo_id')
			->toArray();

		$existing_photo_ids = DB::table('photos_tags')
			->where('tag_id', $into->id)
			->whereIn('photo_id', $source_photo_ids)
			->select('photo_id')
			->pluck('photo_id')
			->toArray();

		// Those are the photos we need to add to the destination tag.
		$photo_ids_to_add = array_diff($source_photo_ids, $existing_photo_ids);

		DB::transaction(function () use (&$photo_ids_to_add, &$into, &$source, &$source_photo_ids): void {
			if (count($photo_ids_to_add) > 0) {
				$insert_data = array_map(function ($photo_id) use ($into): array {
					return [
						'photo_id' => $photo_id,
						'tag_id' => $into->id,
					];
				}, $photo_ids_to_add);
				DB::table('photos_tags')->insert($insert_data);
			}

			DB::table('photos_tags')
				->where('tag_id', $source->id)
				->whereIn('photo_id', $source_photo_ids) // Only the photos associated with the source tag and owned by the user
				->delete();
		});
	}

	private function handleTagAlbums(Tag $source, Tag $into, User $user): void
	{
		// Select all the albums impacted by this tag.
		$source_tag_ids = DB::table('tag_albums_tags')
			->where('tag_id', $source->id)
			->when(
				$user->may_administrate === false,
				fn ($q) => $q
					->whereExists(fn (Builder $query) => $query->select(DB::raw(1))
							->from('base_albums')
							->whereColumn('base_albums.id', 'tag_albums_tags.album_id')
							->where('base_albums.owner_id', $user->id)
					)
			)
			->select('album_id')
			->pluck('album_id')
			->toArray();

		$existing_albums_ids = DB::table('tag_albums_tags')
			->where('tag_id', $into->id)
			->whereIn('album_id', $source_tag_ids)
			->select('album_id')
			->pluck('album_id')
			->toArray();

		// Those are the albums we need to add to the destination tag.
		$album_ids_to_add = array_diff($source_tag_ids, $existing_albums_ids);

		DB::transaction(function () use (&$album_ids_to_add, &$into, &$source, &$source_tag_ids): void {
			if (count($album_ids_to_add) > 0) {
				$insert_data = array_map(function ($album_id) use ($into): array {
					return [
						'album_id' => $album_id,
						'tag_id' => $into->id,
					];
				}, $album_ids_to_add);
				DB::table('tag_albums_tags')->insert($insert_data);
			}

			DB::table('tag_albums_tags')
				->where('tag_id', $source->id)
				->whereIn('album_id', $source_tag_ids) // Only the albums associated with the source tag and owned by the user
				->delete();
		});
	}

	/**
	 * Given a source tag and a destination tag, this method transfers the
	 * album-level tag associations (Feature 050) introduced by
	 * {@link \App\Models\Album::tags()} from the source tag to the
	 * destination tag. Mirrors {@link self::handleTagAlbums()}.
	 */
	private function handleAlbums(Tag $source, Tag $into, User $user): void
	{
		// Select all the albums impacted by this tag.
		$source_album_ids = DB::table('albums_tags')
			->where('tag_id', $source->id)
			->when(
				$user->may_administrate === false,
				fn ($q) => $q
					->whereExists(fn (Builder $query) => $query->select(DB::raw(1))
							->from('base_albums')
							->whereColumn('base_albums.id', 'albums_tags.album_id')
							->where('base_albums.owner_id', $user->id)
					)
			)
			->select('album_id')
			->pluck('album_id')
			->toArray();

		$existing_album_ids = DB::table('albums_tags')
			->where('tag_id', $into->id)
			->whereIn('album_id', $source_album_ids)
			->select('album_id')
			->pluck('album_id')
			->toArray();

		// Those are the albums we need to add to the destination tag.
		$album_ids_to_add = array_diff($source_album_ids, $existing_album_ids);

		DB::transaction(function () use (&$album_ids_to_add, &$into, &$source, &$source_album_ids): void {
			if (count($album_ids_to_add) > 0) {
				$insert_data = array_map(function ($album_id) use ($into): array {
					return [
						'album_id' => $album_id,
						'tag_id' => $into->id,
					];
				}, $album_ids_to_add);
				DB::table('albums_tags')->insert($insert_data);
			}

			DB::table('albums_tags')
				->where('tag_id', $source->id)
				->whereIn('album_id', $source_album_ids) // Only the albums associated with the source tag and owned by the user
				->delete();
		});

		AlbumTagsChanged::dispatch([$source->id, $into->id]);
	}
}
