<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Http\Requests\Album;

use App\Constants\PhotoAlbum as PA;
use App\Contracts\Http\Requests\HasPhoto;
use App\Contracts\Http\Requests\RequestAttribute;
use App\Contracts\Models\AbstractAlbum;
use App\Http\Requests\BaseApiRequest;
use App\Models\Album;
use App\Models\Photo;
use App\Models\TagAlbum;
use App\Policies\AlbumPolicy;
use App\Policies\PhotoPolicy;
use App\Rules\RandomIDRule;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class SetAsCoverRequest extends BaseApiRequest implements HasPhoto
{
	public protected(set) ?Photo $photo = null;

	public protected(set) Album|TagAlbum|null $album = null;

	public function authorize(): bool
	{
		return
			Gate::check(AlbumPolicy::CAN_EDIT, [AbstractAlbum::class, $this->album]) &&
			Gate::check(PhotoPolicy::CAN_EDIT, [Photo::class, $this->photo]) &&
			($this->album->cover_id === $this->photo->id || $this->isEligibleCover());
	}

	/**
	 * Whether the photo may become the cover of the album.
	 *
	 * The asset endpoint serves an album's cover to everyone who may access
	 * the album, so the cover must already be part of the album. Removing
	 * the current cover (the toggle in {@link \App\Http\Controllers\Gallery\AlbumController::cover()})
	 * shows nothing and is not checked.
	 */
	private function isEligibleCover(): bool
	{
		return $this->album instanceof Album
			? $this->isInAlbumTree($this->album)
			: $this->isOwnedPhotoOfTagAlbum($this->album);
	}

	/**
	 * Whether the photo is in the album or in one of its descendants,
	 * as checked by {@link UpdateAlbumRequest::authorize()}.
	 */
	private function isInAlbumTree(Album $album): bool
	{
		return DB::table(PA::PHOTO_ALBUM)
			->join('albums', 'albums.id', '=', PA::ALBUM_ID)
			->where(PA::PHOTO_ID, $this->photo->id)
			->where('albums._lft', '>=', $album->_lft)
			->where('albums._rgt', '<=', $album->_rgt)
			->exists();
	}

	/**
	 * Whether the photo is one of the tag album's photos and belongs to the
	 * owner of the tag album (admins excepted).
	 *
	 * Matching the tags is not enough: whoever may edit a photo may edit its
	 * tags, and thus bring the photo of another user into their own tag album.
	 */
	private function isOwnedPhotoOfTagAlbum(TagAlbum $album): bool
	{
		return
			(Auth::user()?->may_administrate === true || $this->photo->owner_id === $album->owner_id) &&
			$album->photos()->getQuery()->whereKey($this->photo->id)->exists();
	}

	/**
	 * {@inheritDoc}
	 */
	public function rules(): array
	{
		return [
			RequestAttribute::ALBUM_ID_ATTRIBUTE => ['required', new RandomIDRule(false)],
			RequestAttribute::PHOTO_ID_ATTRIBUTE => ['required', new RandomIDRule(false)],
		];
	}

	/**
	 * {@inheritDoc}
	 */
	protected function processValidatedValues(array $values, array $files): void
	{
		$album = $this->album_factory->findBaseAlbumOrFail(
			$values[RequestAttribute::ALBUM_ID_ATTRIBUTE]
		);

		if (!$album instanceof Album && !$album instanceof TagAlbum) {
			throw ValidationException::withMessages([RequestAttribute::ALBUM_ID_ATTRIBUTE => 'album type not supported.']);
		}

		$this->album = $album;
		/** @var string $photo_id */
		$photo_id = $values[RequestAttribute::PHOTO_ID_ATTRIBUTE];
		$this->photo = Photo::query()->findOrFail($photo_id);
	}
}