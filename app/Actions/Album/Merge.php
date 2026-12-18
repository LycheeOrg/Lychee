<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Album;

use App\Actions\Comment\CommentReferences;
use App\Constants\PhotoAlbum as PA;
use App\Constants\QueryLimits;
use App\DTO\AlbumMergeResult;
use App\DTO\ChildrenMoveResult;
use App\DTO\PhotoAlbumRow;
use App\Events\AlbumChildrenChanged;
use App\Events\AlbumListingCacheFlushRequested;
use App\Events\PhotoSaved;
use App\Exceptions\Internal\QueryBuilderException;
use App\Exceptions\ModelDBException;
use App\Models\Album;
use App\Services\AlbumRowValues;
use App\Services\BucketKeyWriter;
use App\Services\PhotoHighlightSync;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

readonly class Merge
{
	public function __construct(
		private PhotoHighlightSync $photo_highlight_sync,
		private BucketKeyWriter $bucket_key_writer,
		private AlbumRowValues $row_values,
		private CommentReferences $comment_references,
	) {
	}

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
	 * Feature 129, FR-129-10: the target's new rows carry the per-album values
	 * of the origin rows; for a photo in several origins, the origin listed
	 * first in $albums wins.
	 *
	 * @param Collection<int,Album> $albums in request order
	 *
	 * @throws ModelNotFoundException
	 * @throws ModelDBException
	 * @throws QueryBuilderException
	 */
	public function do(Album $target_album, Collection $albums): void
	{
		$origin_ids = $albums->pluck('id')->all();

		$outcome = DB::transaction(function () use ($target_album, $albums, $origin_ids): AlbumMergeResult {
			$photo_ids = $this->photoIdsOf($origin_ids);
			$this->moveLinks($photo_ids, $origin_ids, $target_album->id);
			// Feature 133, D19: the comments follow the photos to the target.
			$this->comment_references->moveAlbums($origin_ids, $target_album->id);
			$children = $this->moveChildren($target_album, $albums);
			$target_album->fixOwnershipOfChildren();
			new SyncRecursiveNsfw()->do();

			return new AlbumMergeResult($photo_ids, $children);
		});

		// Re-linking photos via raw pivot writes above bypasses every photo-level
		// model event, which the PersonAlbum "matching albums" cache (see
		// AlbumRepository::getMatchingAlbumsForPersonPaginated()) depends on to
		// know a photo's containing albums changed. Dispatch a single batched
		// PhotoSaved (precise, cheap eviction) rather than a coarse flush —
		// merges are common enough that a global flush would defeat this cache.
		PhotoSaved::dispatchIf($outcome->photo_ids !== [], $outcome->photo_ids);
		$this->photo_highlight_sync->recomputeAndNotify($outcome->photo_ids);
		AlbumListingCacheFlushRequested::dispatchIf($outcome->children->moved_descendants);
		AlbumChildrenChanged::dispatchIf($outcome->children->target_gains_children, [$target_album->id]);

		// Feature 133, D19: a comment written to an origin since the transaction
		// (the listeners above take time) follows too, rather than being deleted.
		$this->comment_references->moveAlbums($origin_ids, $target_album->id);

		// Now we delete the source albums
		// We must use the special `Delete` action in order to not break the
		// tree.
		new Delete()->do($origin_ids);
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
	 * @param string[] $origin_ids in request order
	 */
	private function moveLinks(array $photo_ids, array $origin_ids, string $target_id): void
	{
		foreach (array_chunk($photo_ids, QueryLimits::ID_CHUNK_SIZE) as $chunk) {
			// Read the values before any row goes; the first origin wins.
			$carried = [];
			foreach ($origin_ids as $origin_id) {
				$carried += $this->row_values->of($chunk, $origin_id);
			}
			$existing = $this->row_values->of($chunk, $target_id);

			// Delete the existing links at destination (avoid duplicates key contraint)
			DB::table(PA::PHOTO_ALBUM)
				->whereIn(PA::PHOTO_ID, $chunk)
				->where(PA::ALBUM_ID, '=', $target_id)
				->delete();

			// Insert the new links
			DB::table(PA::PHOTO_ALBUM)
				->insert(array_map(fn (string $id): array => [
					'photo_id' => $id,
					'album_id' => $target_id,
					// An existing row keeps its values, else the carried ones (Q-129-35).
					...($existing[$id] ?? $carried[$id] ?? new PhotoAlbumRow())->toColumns(),
				], $chunk));

			// Bucket keys of the new rows, from their own highlight (FR-129-06).
			$this->bucket_key_writer->writePhotoAlbumKeys(fn (Builder $q) => $q->where('album_id', '=', $target_id)->whereIn('photo_id', $chunk));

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
	 * @return ChildrenMoveResult whether the target gained children, and whether one of them has descendants
	 */
	private function moveChildren(Album $target_album, Collection $albums): ChildrenMoveResult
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

		return new ChildrenMoveResult($target_gains_children, $moved_descendants);
	}
}
