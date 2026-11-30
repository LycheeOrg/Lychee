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
use App\Events\PersonAlbumSaved;
use App\Events\TagAlbumSaved;
use App\Models\AccessPermission;
use App\Models\Album;
use App\Models\Extensions\BaseAlbum;
use App\Models\PersonAlbum;
use App\Models\TagAlbum;
use Illuminate\Support\Facades\DB;

class Transfer
{
	/**
	 * Transfers the ownership of the album to the user.
	 *
	 * The ownership changes in one transaction, together with the NSFW flags of
	 * the album that becomes a root: a failure leaves the album, its sub-albums
	 * and its permissions as they were. Listeners run once that transaction is
	 * committed.
	 */
	public function do(BaseAlbum $base_album, int $user_id): void
	{
		// If this is an Album, we also need to fix the children and photos ownership
		if ($base_album instanceof Album) {
			$this->transferAlbum($base_album, $user_id);

			return;
		}

		DB::transaction(fn () => $this->changeOwner($base_album, $user_id));

		match (true) {
			$base_album instanceof TagAlbum => TagAlbumSaved::dispatch([$base_album->id]),
			$base_album instanceof PersonAlbum => PersonAlbumSaved::dispatch($base_album),
			default => null,
		};
	}

	private function transferAlbum(Album $album, int $user_id): void
	{
		$old_parent_id = $album->parent_id;
		$has_descendants = !$album->isLeaf();

		DB::transaction(function () use ($album, $user_id): void {
			$this->changeOwner($album, $user_id);
			$album->makeRoot();
			$album->save();
			$album->fixOwnershipOfChildren();
			(new SyncRecursiveNsfw())->do();
		});

		AlbumSaved::dispatch([$album->id], [$album->parent_id]);
		AlbumChildrenChanged::dispatchIf($old_parent_id !== null, [$old_parent_id]);
		AlbumListingCacheFlushRequested::dispatchIf($has_descendants);
	}

	private function changeOwner(BaseAlbum $base_album, int $user_id): void
	{
		$base_album->owner_id = $user_id;
		$base_album->save();

		// No longer necessary because we transfer the ownership
		AccessPermission::query()->where('base_album_id', '=', $base_album->get_id())->where('user_id', '=', $user_id)->delete();
	}
}
