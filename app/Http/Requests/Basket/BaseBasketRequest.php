<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Http\Requests\Basket;

use App\Contracts\Http\Requests\HasBasket;
use App\Contracts\Models\AbstractAlbum;
use App\Http\Requests\BaseApiRequest;
use App\Http\Requests\Traits\HasBasketTrait;
use App\Models\Album;
use App\Models\Photo;
use App\Policies\AlbumPolicy;
use Illuminate\Support\Facades\Gate;

abstract class BaseBasketRequest extends BaseApiRequest implements HasBasket
{
	use HasBasketTrait;

	/**
	 * Prepare the data for validation.
	 *
	 * @return void
	 */
	protected function prepareForValidation(): void
	{
		$this->prepareBasket();
	}

	/**
	 * Whether the current user may access the given album.
	 *
	 * @param Album|null $album
	 *
	 * @return bool
	 */
	protected function canAccessAlbum(?Album $album): bool
	{
		return $album !== null && Gate::check(AlbumPolicy::CAN_ACCESS, [AbstractAlbum::class, $album]);
	}

	/**
	 * Whether the photo belongs to the album and the current user may access that album.
	 *
	 * @param Photo  $photo
	 * @param string $album_id
	 *
	 * @return bool
	 */
	protected function canAccessPhotoInAlbum(Photo $photo, string $album_id): bool
	{
		return $this->canAccessAlbum($photo->albums()->where('albums.id', $album_id)->first());
	}
}
