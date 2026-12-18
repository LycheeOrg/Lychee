<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Photo;

use App\Actions\Comment\CommentReferences;
use App\Actions\Shop\PurchasableService;
use App\Actions\User\Notify;
use App\Constants\PhotoAlbum as PA;
use App\Constants\QueryLimits;
use App\Contracts\Models\AbstractAlbum;
use App\DTO\PhotoAlbumRow;
use App\Events\AlbumSaved;
use App\Events\PhotoDeleted;
use App\Events\PhotoMoved;
use App\Events\PhotoSaved;
use App\Models\Album;
use App\Models\Photo;
use App\Models\Purchasable;
use App\Services\AlbumRowValues;
use App\Services\PhotoBucketComputer;
use App\Services\PhotoHighlightSync;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

readonly class MoveOrDuplicate
{
	public function __construct(
		private PurchasableService $purchasable_service,
		private PhotoBucketComputer $bucket_computer,
		private Notify $notify,
		private AlbumRowValues $row_values,
		private PhotoHighlightSync $highlight_sync,
		private CommentReferences $comment_references,
	) {
	}

	/**
	 * Move or Duplicates a set of photos.
	 *
	 * If $from_album = $to_album, this is a duplication.
	 * If $from_album != $to_album, this is a move.
	 *
	 * Feature 129, FR-129-10: the new rows carry `is_highlighted`, `cull_status`
	 * and `colour_label` from the source album (the origin of a move, or
	 * `$copy_source` for a copy), whoever links (Q-129-35); a destination row
	 * that already existed keeps its own values.
	 *
	 * @param Collection<int,Photo> $photos      the source photos
	 * @param AbstractAlbum         $from_album  the origin album; `null` means root album
	 * @param Album                 $to_album    the destination album; `null` means root album
	 * @param Album|null            $copy_source for a copy: the album the user copies from, if any
	 */
	public function do(Collection $photos, ?AbstractAlbum $from_album, ?Album $to_album, ?Album $copy_source = null): void
	{
		// Extract the photos Ids.
		$photos_ids = $photos->pluck('id')->all();

		// Read the values before any row is deleted.
		$source = $copy_source ?? ($from_album instanceof Album && $from_album->id !== $to_album?->id ? $from_album : null);
		$carried = $this->row_values->of($photos_ids, $source?->id);
		$existing = $to_album === null ? [] : $this->row_values->of($photos_ids, $to_album->id);

		if ($from_album !== null) {
			// Delete the existing links.
			DB::table(PA::PHOTO_ALBUM)
				->whereIn(PA::PHOTO_ID, $photos_ids)
				->where(PA::ALBUM_ID, '=', $from_album->id)
				->delete();

			// Dispatch event for origin album (photos moved out)
			if ($from_album instanceof Album) {
				AlbumSaved::dispatch([$from_album->id], [$from_album->parent_id]);
			}
		}

		// Dispatch event for source album (photos removed)
		PhotoDeleted::dispatchIf($from_album !== null, $from_album?->id);

		if ($to_album !== null) {
			// Delete the existing links at destination (avoid duplicates key contraint)
			// If $from === to this operation is not needed.
			DB::table(PA::PHOTO_ALBUM)
				->whereIn(PA::PHOTO_ID, $photos_ids)
				->where(PA::ALBUM_ID, '=', $to_album->id)
				->delete();

			// Each new pivot row's key, for $to_album's effective photo sort
			// column (FR-092-03). A photo kept in its $from_album link too
			// (the "copy" case) keeps that other row's key untouched.
			$column = $to_album->getEffectivePhotoSorting()->column;

			// Add the new links.
			DB::table(PA::PHOTO_ALBUM)->insert($photos->map(function (Photo $photo) use ($to_album, $column, $carried, $existing): array {
				// An existing row keeps its values, else the carried ones (Q-129-35).
				$row = $existing[$photo->id] ?? $carried[$photo->id] ?? new PhotoAlbumRow();

				return [
					'photo_id' => $photo->id,
					'album_id' => $to_album->id,
					'bucket_key' => $this->bucket_computer->keyForPhoto($column, $photo, $row->is_highlighted),
					...$row->toColumns(),
				];
			})->all());

			// Dispatch event for destination album (photos added)
			AlbumSaved::dispatch([$to_album->id], [$to_album->parent_id]);
		}

		// Feature 133, FR-133-06: comments of the origin lose their reference
		// to the photos, unless they come straight back to it. Last of the link
		// changes, so a failure here never leaves a photo without its new album.
		if ($from_album instanceof Album && $from_album->id !== $to_album?->id) {
			$this->comment_references->clearForLinks($from_album->id, $photos_ids);
		}

		// photos.is_highlighted follows the rows (Feature 129, FR-129-09).
		$this->highlight_sync->recomputeAndNotify($photos_ids);

		// Dispatch PhotoSaved whenever a photo's album links were mutated in
		// any way (link gained, lost, or both). This covers cross-album
		// moves, the same-album "copy" case (CopyPhotosRequest, where
		// $from_album === $to_album and PhotoMoved below never fires), and
		// the move-to-root-album case ($to_album === null, no link gained),
		// so listeners depending on a photo's containing albums (e.g. the
		// TagAlbum/PersonAlbum "matching albums" cache) are notified either way.
		if ($from_album !== null || $to_album !== null) {
			PhotoSaved::dispatch($photos_ids);
		}

		// In case of move, we need to remove the header_id of said photos.
		if ($from_album !== null && $from_album->id !== $to_album?->id) {
			Album::query()
				->where('id', '=', $from_album->id)
				->whereIn('header_id', $photos->map(fn (Photo $p) => $p->id))
				->update(['header_id' => null]);

			$this->applyToPurchasables($photos_ids, $from_album->id, $to_album?->id);

			// Dispatch a single batched PhotoMoved for the moved photos (cross-album move only; not duplication).
			if ($to_album !== null) {
				PhotoMoved::dispatch($photos_ids, $from_album->id, $to_album->id);
			}
		}

		$this->notify->doMany($photos);
	}

	/**
	 * This function is called only when moving photos from one album to another.
	 * If we do a duplication, then we do not flag the dupplicate as purchasable.
	 *
	 * Now considering the following cases while moving from
	 * album A to album B, where A has a purchasable P1 for photo X:
	 * - If B is null (root album), we delete P1.
	 * - If B already has a purchasable P2 for photo X, we do nothing (delete P1, keep P2).
	 * - If B has no purchasable for photo X, we "move" P1 to B.
	 *
	 * @param string[] $photo_ids
	 */
	private function applyToPurchasables(array $photo_ids, string $from_album_id, ?string $new_album_id): void
	{
		foreach (array_chunk($photo_ids, QueryLimits::ID_CHUNK_SIZE) as $chunk) {
			$purchasables = Purchasable::query()
				->whereIn('photo_id', $chunk)
				->where('album_id', $from_album_id)
				->get();

			// There is no purchasable in the source album, so nothing to do.
			if ($purchasables->isEmpty()) {
				continue;
			}

			$photo_ids_with_destination_purchasable = $this->photoIdsWithPurchasableIn($purchasables->pluck('photo_id')->all(), $new_album_id);
			foreach ($purchasables as $purchasable) {
				// Moving to root album, or there is already a purchasable there: delete the one in the source album.
				if ($new_album_id === null || in_array($purchasable->photo_id, $photo_ids_with_destination_purchasable, true)) {
					$this->purchasable_service->deletePurchasable($purchasable);
					continue;
				}

				$purchasable->album_id = $new_album_id;
				$purchasable->save();
			}
		}
	}

	/**
	 * @param string[] $photo_ids
	 *
	 * @return string[] the photos among `$photo_ids` which already have a purchasable in the album (none for the root album)
	 */
	private function photoIdsWithPurchasableIn(array $photo_ids, ?string $album_id): array
	{
		if ($album_id === null) {
			return [];
		}

		return Purchasable::query()
			->whereIn('photo_id', $photo_ids)
			->where('album_id', $album_id)
			->pluck('photo_id')
			->all();
	}
}
