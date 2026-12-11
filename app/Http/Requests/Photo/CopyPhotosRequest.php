<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Http\Requests\Photo;

use App\Contracts\Http\Requests\HasAlbum;
use App\Contracts\Http\Requests\HasPhotos;
use App\Contracts\Http\Requests\RequestAttribute;
use App\Contracts\Models\AbstractAlbum;
use App\Http\Requests\BaseApiRequest;
use App\Http\Requests\Traits\Authorize\AuthorizeCanMovePhotosTrait;
use App\Models\Album;
use App\Models\Photo;
use App\Policies\AlbumPolicy;
use App\Rules\AlbumIDRule;
use App\Rules\RandomIDRule;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

class CopyPhotosRequest extends BaseApiRequest implements HasPhotos, HasAlbum
{
	use AuthorizeCanMovePhotosTrait {
		authorize as authorizeMove;
	}

	/**
	 * @var Collection<int,Photo>
	 */
	public protected(set) Collection $photos;

	public protected(set) ?Album $album = null;

	/**
	 * The album the user copies from (`from_id`, Feature 129, FR-129-10), if any.
	 */
	public protected(set) ?AbstractAlbum $from_album = null;

	/**
	 * Where the new rows take their per-album values from: the copied-from
	 * album when it is a regular album.
	 */
	public ?Album $copy_source {
		get => $this->from_album instanceof Album ? $this->from_album : null;
	}

	/**
	 * {@inheritDoc}
	 */
	public function rules(): array
	{
		return [
			RequestAttribute::PHOTO_IDS_ATTRIBUTE => 'required|array|min:1',
			RequestAttribute::PHOTO_IDS_ATTRIBUTE . '.*' => ['required', new RandomIDRule(false)],
			RequestAttribute::ALBUM_ID_ATTRIBUTE => ['present', new RandomIDRule(true)],
			RequestAttribute::FROM_ID_ATTRIBUTE => ['sometimes', new AlbumIDRule(true)],
		];
	}

	/**
	 * {@inheritDoc}
	 */
	protected function processValidatedValues(array $values, array $files): void
	{
		/** @var array<int,string> $photos_ids */
		$photos_ids = $values[RequestAttribute::PHOTO_IDS_ATTRIBUTE];
		$this->photos = Photo::query()->findOrFail($photos_ids);
		/** @var string|null */
		$target_album_id = $values[RequestAttribute::ALBUM_ID_ATTRIBUTE];
		$this->album = $target_album_id === null ?
			null :
			Album::query()->findOrFail($target_album_id);
		$this->from_album = $this->album_factory->findNullalbleAbstractAlbumOrFail($values[RequestAttribute::FROM_ID_ATTRIBUTE] ?? null);
	}

	/**
	 * Moving rights as for a move, plus access to the album copied from
	 * (Feature 129, Q-129-21 B: an inaccessible `from_id` is refused).
	 */
	public function authorize(): bool
	{
		return $this->authorizeMove() &&
			(!$this->from_album instanceof AbstractAlbum || Gate::check(AlbumPolicy::CAN_ACCESS, [AbstractAlbum::class, $this->from_album]));
	}
}
