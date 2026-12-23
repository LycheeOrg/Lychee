<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Http\Requests\Photo\Versions;

use App\Contracts\Http\Requests\HasPhoto;
use App\Contracts\Http\Requests\RequestAttribute;
use App\Http\Requests\BaseApiRequest;
use App\Http\Requests\Traits\Authorize\AuthorizeCanEditPhotoTrait;
use App\Models\Photo;
use App\Rules\RandomIDRule;

/**
 * Feature 134 (FR-134-17, API-134-04): `DELETE /api/v2/Photo::version`.
 *
 * The version is named by `size_variant_id`, the id of its original
 * (Q-134-26); the action refuses the current version's: it goes with the
 * photo only.
 * Users who may edit the photo; SE is checked by the route middleware.
 */
class DeletePhotoVersionRequest extends BaseApiRequest implements HasPhoto
{
	use AuthorizeCanEditPhotoTrait;

	public protected(set) ?Photo $photo = null;
	public protected(set) int $size_variant_id;

	public function rules(): array
	{
		return [
			RequestAttribute::PHOTO_ID_ATTRIBUTE => ['required', new RandomIDRule(false)],
			RequestAttribute::SIZE_VARIANT_ID_ATTRIBUTE => ['required', 'integer', 'min:1'],
		];
	}

	protected function processValidatedValues(array $values, array $files): void
	{
		/** @var string $photo_id */
		$photo_id = $values[RequestAttribute::PHOTO_ID_ATTRIBUTE];
		$this->photo = Photo::query()->findOrFail($photo_id);
		$this->size_variant_id = intval($values[RequestAttribute::SIZE_VARIANT_ID_ATTRIBUTE]);
	}
}
