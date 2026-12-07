<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Http\Requests\Traits;

use App\Constants\PhotoAlbum as PA;
use App\Contracts\Http\Requests\RequestAttribute;
use App\Models\Album;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Feature 129, FR-129-01 … 03: per-album writes name a regular album that
 * holds every given photo.
 */
trait HasRegularAlbumHoldingPhotosTrait
{
	/**
	 * The regular album named by `$album_id`, provided it contains every photo.
	 *
	 * @param string[] $photo_ids
	 *
	 * @throws ValidationException
	 */
	protected static function regularAlbumHolding(string $album_id, array $photo_ids): Album
	{
		$album = Album::query()->with(['access_permissions'])->find($album_id);
		if ($album === null) {
			throw ValidationException::withMessages([RequestAttribute::ALBUM_ID_ATTRIBUTE => 'The album must be a regular album.']);
		}

		$linked = DB::table(PA::PHOTO_ALBUM)->where(PA::ALBUM_ID, '=', $album_id)->whereIn(PA::PHOTO_ID, $photo_ids)->count();
		if ($linked !== count($photo_ids)) {
			throw ValidationException::withMessages([RequestAttribute::PHOTO_IDS_ATTRIBUTE => 'Every photo must be in the album.']);
		}

		return $album;
	}
}
