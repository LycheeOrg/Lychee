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
use App\Enum\ColourLabel;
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
 * Set or clear the colour label of photos in one album (Feature 129, FR-129-03).
 *
 * The album must be a regular album containing every given photo; the user
 * needs the cull right on it (FR-129-07). Pro only (route middleware).
 */
class SetPhotosColourLabelRequest extends BaseApiRequest implements HasPhotos
{
	use HasRegularAlbumHoldingPhotosTrait;

	/**
	 * @var Collection<int,Photo>
	 */
	public protected(set) Collection $photos;

	public protected(set) Album $album;

	public protected(set) ?ColourLabel $colour_label = null;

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
			RequestAttribute::COLOUR_LABEL_ATTRIBUTE => ['present', 'nullable', new Enum(ColourLabel::class)],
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
		$this->colour_label = ColourLabel::tryFrom((string) ($values[RequestAttribute::COLOUR_LABEL_ATTRIBUTE] ?? ''));
	}
}
