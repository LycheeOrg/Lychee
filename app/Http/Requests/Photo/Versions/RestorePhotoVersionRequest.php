<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Http\Requests\Photo\Versions;

use App\Contracts\Http\Requests\HasFromAlbum;
use App\Contracts\Http\Requests\HasPhoto;
use App\Contracts\Http\Requests\RequestAttribute;
use App\Contracts\Models\AbstractAlbum;
use App\Http\Requests\BaseApiRequest;
use App\Http\Requests\Traits\Authorize\AuthorizeCanEditPhotoTrait;
use App\Models\Photo;
use App\Rules\RandomIDRule;

/**
 * Feature 134 (FR-134-16, API-134-03): `POST /api/v2/Photo::restoreVersion`.
 *
 * The body of `Photo::rotate` with `size_variant_id` instead of `direction`:
 * the id of the original of the version to make current (Q-134-26).
 * Users who may edit the photo; SE is checked by the route middleware.
 */
class RestorePhotoVersionRequest extends BaseApiRequest implements HasPhoto, HasFromAlbum
{
	use AuthorizeCanEditPhotoTrait;

	public protected(set) ?Photo $photo = null;
	public protected(set) ?AbstractAlbum $from_album = null;
	public protected(set) int $size_variant_id;

	public function rules(): array
	{
		return [
			RequestAttribute::PHOTO_ID_ATTRIBUTE => ['required', new RandomIDRule(false)],
			RequestAttribute::SIZE_VARIANT_ID_ATTRIBUTE => ['required', 'integer', 'min:1'],
			RequestAttribute::FROM_ID_ATTRIBUTE => ['present', new RandomIDRule(true)],
		];
	}

	protected function processValidatedValues(array $values, array $files): void
	{
		/** @var string $photo_id */
		$photo_id = $values[RequestAttribute::PHOTO_ID_ATTRIBUTE];
		$this->photo = Photo::query()->findOrFail($photo_id);
		$this->size_variant_id = intval($values[RequestAttribute::SIZE_VARIANT_ID_ATTRIBUTE]);
		$this->from_album = $this->album_factory->findNullalbleAbstractAlbumOrFail($values[RequestAttribute::FROM_ID_ATTRIBUTE]);
	}
}
