<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Album;

use App\Constants\PhotoAlbum as PA;
use App\Constants\QueryLimits;
use App\Events\AlbumChildrenChanged;
use App\Events\AlbumListingCacheFlushRequested;
use App\Events\PhotoSaved;
use App\Exceptions\Internal\QueryBuilderException;
use App\Exceptions\ModelDBException;
use App\Models\Album;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class Merge
{
	/**
	 * Merges the content of the given source albums (photos and sub-albums)
	 * into the target.
	 *
	 * Moving the photos and sub-albums runs in one transaction, together with the
	 * NSFW flags that follow the sub-albums: a failure leaves the source albums and
	 * the target as they were. Listeners and the deletion of the emptied source
	 * albums (its own transaction, its jobs after its commit) only start once that
	 * transaction is committed.
	 *
	 * @param Collection<int,Album> $albums
	 *
	 * @throws ModelNotFoundException
	 * @throws ModelDBException
	 * @throws QueryBuilderException
	 */
	public function do(Album $target_album, Collection $albums): void
	{
		$origin_ids = $albums->pluck('id')->all();

		/** @var array{0:string[],1:bool,2:bool} $outcome */
		$outcome = DB::transaction(function () use ($target_album, $albums, $origin_ids): array {
			$photos_ids = $this->photoIdsOf($origin_ids);
			$this->moveLinks($photos_ids, $origin_ids, $target_album->id);
			[$target_gains_children, $moved_descendants] = $this->moveChildren($target_album, $albums);
			$target_album->fixOwnershipOfChildren();
			(new SyncRecursiveNsfw())->do();

			return [$photos_ids, $target_gains_children, $moved_descendants];
		});
		[$photos_ids, $target_gains_children, $moved_descendants] = $outcome;

		// Re-linking photos via raw pivot writes above bypasses every photo-level
		// model event, which the PersonAlbum "matching albums" cache (see
		// AlbumRepository::getMatchingAlbumsForPersonPaginated()) depends on to
		// know a photo's containing albums changed. Dispatch a single batched
		// PhotoSaved (precise, cheap eviction) rather than a coarse flush —
		// merges are common enough that a global flush would defeat this cache.
		PhotoSaved::dispatchIf($photos_ids !== [], $photos_ids);
		AlbumListingCacheFlushRequested::dispatchIf($moved_descendants);
		AlbumChildrenChanged::dispatchIf($target_gains_children, [$target_album->id]);

		// Now we delete the source albums
		// We must use the special `Delete` action in order to not break the
		// tree.
		(new Delete())->do($origin_ids);
	}

	/**
	 * @param string[] $album_ids
	 *
	 * @return string[] the photos of the albums, each once even when it is in several of them
	 */
	private function photoIdsOf(array $album_ids): array
	{
		$photo_ids = [];
		foreach (array_chunk($album_ids, QueryLimits::ID_CHUNK_SIZE) as $chunk) {
			$photo_ids = array_merge($photo_ids, DB::table(PA::PHOTO_ALBUM)->whereIn(PA::ALBUM_ID, $chunk)->pluck(PA::PHOTO_ID)->all());
		}

		return array_values(array_unique($photo_ids));
	}

	/**
	 * Links the photos to the target instead of the origin albums.
	 *
	 * @param string[] $photo_ids
	 * @param string[] $origin_ids
	 */
	private function moveLinks(array $photo_ids, array $origin_ids, string $target_id): void
	{
		foreach (array_chunk($photo_ids, QueryLimits::ID_CHUNK_SIZE) as $chunk) {
			// Delete the existing links at destination (avoid duplicates key contraint)
			DB::table(PA::PHOTO_ALBUM)
				->whereIn(PA::PHOTO_ID, $chunk)
				->where(PA::ALBUM_ID, '=', $target_id)
				->delete();

			// Insert the new links
			DB::table(PA::PHOTO_ALBUM)
				->insert(array_map(fn (string $id) => ['photo_id' => $id, 'album_id' => $target_id], $chunk));

			// Delete the existing links from the origins
			foreach (array_chunk($origin_ids, QueryLimits::ID_CHUNK_SIZE) as $origin_chunk) {
				DB::table(PA::PHOTO_ALBUM)
					->whereIn(PA::PHOTO_ID, $chunk)
					->whereIn(PA::ALBUM_ID, $origin_chunk)
					->delete();
			}
		}
	}

	/**
	 * Appends the sub-albums of the source albums to the target.
	 *
	 * @param Collection<int,Album> $albums
	 *
	 * @return array{0:bool,1:bool} whether the target gained children, and whether one of them has descendants
	 */
	private function moveChildren(Album $target_album, Collection $albums): array
	{
		$target_gains_children = false;
		$moved_descendants = false;
		foreach ($albums as $album) {
			foreach ($album->children as $child_album) {
				$target_gains_children = true;
				$moved_descendants = $moved_descendants || !$child_album->isLeaf();

				// Don't set attribute `parent_id` manually, but use specialized
				// methods of the nested set `NodeTrait` to keep the enumeration
				// of the tree consistent
				// `appendNode` also internally calls `save` on the model
				$target_album->appendNode($child_album);
			}
		}

		return [$target_gains_children, $moved_descendants];
	}
}
