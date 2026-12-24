<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Photo\StructOfArrays;

use App\Contracts\Models\AbstractAlbum;
use App\Eloquent\FixedQueryBuilder;
use App\Models\User;

/**
 * Whether a user finds a photo in the listing of an album: the query of the
 * listing itself, so a photo waiting for moderation or a reject hidden from
 * this viewer is not found. The photo is not loaded.
 *
 * Does not check that the user may open the album.
 */
class IsPhotoListed
{
	use ResolvesPhotoSource;

	public function do(AbstractAlbum $album, string $photo_id, ?User $user): bool
	{
		return $this->resolvePhotoQuery(
			$album,
			$user,
			function (FixedQueryBuilder $query) use ($photo_id): void {
				$query->where('photos.id', '=', $photo_id);
			},
		)->exists();
	}
}
