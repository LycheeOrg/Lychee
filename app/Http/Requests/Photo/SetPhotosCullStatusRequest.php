<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Http\Requests\Photo;

use App\Contracts\Http\Requests\HasPhotos;
use App\Contracts\Http\Requests\RequestAttribute;
use App\Contracts\Models\AbstractAlbum;
use App\Enum\CullStatus;
use App\Http\Requests\BaseApiRequest;
use App\Http\Requests\Traits\HasRegularAlbumHoldingPhotosTrait;
use App\Models\Album;
use App\Models\Photo;
use App\Policies\AlbumPolicy;
use App\Rules\RandomIDRule;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rules\Enum;

/**
 * Set or clear the cull status of photos in one album (Feature 129, FR-129-02).
 *
 * The album must be a regular album containing every given photo; the user
 * needs the cull right on it (FR-129-07). Pro only (route middleware).
 */
class SetPhotosCullStatusRequest extends BaseApiRequest implements HasPhotos
{
	use HasRegularAlbumHoldingPhotosTrait;

	/**
	 * @var Collection<int,Photo>
	 */
	public protected(set) Collection $photos;

	public protected(set) Album $album;

	public protected(set) CullStatus $cull_status;

	public function authorize(): bool
	{
		return Gate::check(AlbumPolicy::CAN_CULL, [AbstractAlbum::class, $this->album]);
	}

	/**
	 * {@inheritDoc}
	 */
	public function rules(): array
	{
		return [
			RequestAttribute::ALBUM_ID_ATTRIBUTE => ['required', new RandomIDRule(false)],
			RequestAttribute::PHOTO_IDS_ATTRIBUTE => 'required|array|min:1',
			RequestAttribute::PHOTO_IDS_ATTRIBUTE . '.*' => ['required', new RandomIDRule(false)],
			// Feature 129, Q-129-23: -1 rejected, 0 unflagged (clears), 1 picked.
			RequestAttribute::CULL_STATUS_ATTRIBUTE => ['required', 'integer', new Enum(CullStatus::class)],
		];
	}

	/**
	 * {@inheritDoc}
	 */
	protected function processValidatedValues(array $values, array $files): void
	{
		/** @var array<int,string> $photo_ids */
		$photo_ids = array_values(array_unique($values[RequestAttribute::PHOTO_IDS_ATTRIBUTE]));
		$this->album = self::regularAlbumHolding($values[RequestAttribute::ALBUM_ID_ATTRIBUTE], $photo_ids);
		$this->photos = Photo::query()->findOrFail($photo_ids);
		$this->cull_status = CullStatus::from(intval($values[RequestAttribute::CULL_STATUS_ATTRIBUTE]));
	}
}
