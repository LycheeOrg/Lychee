<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Album;

use App\Events\AlbumChildrenChanged;
use App\Events\AlbumListingCacheFlushRequested;
use App\Events\AlbumSaved;
use App\Exceptions\ModelDBException;
use App\Models\Album;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class Move
{
	/**
	 * Moves the given albums into the target.
	 *
	 * The albums move in one transaction, together with the NSFW flags that follow
	 * them: a failure leaves every album where it was.
	 * Listeners run once that transaction is committed.
	 *
	 * @param Collection<int,Album> $albums
	 *
	 * @throws ModelNotFoundException
	 * @throws ModelDBException
	 */
	public function do(?Album $target_album, Collection $albums): void
	{
		/** @var Collection<int,string|null> $old_parent_ids */
		$old_parent_ids = $albums->map(fn (Album $album) => $album->parent_id)->unique();
		$moved_album_ids = $albums->pluck('id')->all();
		$moved_descendants = $albums->contains(fn (Album $album): bool => !$album->isLeaf());

		DB::transaction(function () use ($target_album, $albums): void {
			/** @var Album $album */
			foreach ($albums as $album) {
				// Don't set attribute `parent_id` manually, but use specialized
				// methods of the nested set `NodeTrait` to keep the enumeration
				// of the tree consistent
				// `appendNode` and `saveAsRoot` also internally call `save` on the model
				if ($target_album !== null) {
					$target_album->appendNode($album);
				} else {
					$album->saveAsRoot();
				}
			}
			$target_album?->fixOwnershipOfChildren();
			new SyncRecursiveNsfw()->do();
		});

		AlbumListingCacheFlushRequested::dispatchIf($moved_descendants);
		AlbumSaved::dispatchIf($moved_album_ids !== [], $moved_album_ids, [$target_album?->id]);
		AlbumChildrenChanged::dispatchIf($old_parent_ids->isNotEmpty(), $old_parent_ids->all());
	}
}
