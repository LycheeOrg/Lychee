<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Http\Requests\Photo\Versions;

use App\Contracts\Http\Requests\HasPhoto;
use App\Contracts\Http\Requests\RequestAttribute;
use App\Enum\SizeVariantType;
use App\Http\Requests\BaseApiRequest;
use App\Models\Photo;
use App\Policies\PhotoPolicy;
use App\Rules\RandomIDRule;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Feature 134 (FR-134-15, API-134-02):
 * `GET /api/v3/Photo/{photo_id}/versions/{version}/{size_variant}`.
 *
 * Users who may edit the photo; Pro is checked by the route middleware. The
 * variant itself is looked up by the controller, after authorization, so a
 * user who may not edit the photo cannot tell which versions exist.
 */
class GetPhotoVersionFileRequest extends BaseApiRequest implements HasPhoto
{
	public protected(set) ?Photo $photo = null;
	public protected(set) int $version;
	public protected(set) SizeVariantType $size_variant_type;

	public function authorize(): bool
	{
		return Gate::check(PhotoPolicy::CAN_EDIT, [Photo::class, $this->photo]);
	}

	public function rules(): array
	{
		return [
			RequestAttribute::PHOTO_ID_ATTRIBUTE => ['required', new RandomIDRule(false)],
			RequestAttribute::VERSION_ATTRIBUTE => ['required', 'integer', 'min:0'],
			RequestAttribute::SIZE_VARIANT_TOKEN_ATTRIBUTE => ['required', 'string', Rule::in(self::fileTypes())],
		];
	}

	protected function prepareForValidation(): void
	{
		/** @disregard */
		$this->merge([
			RequestAttribute::PHOTO_ID_ATTRIBUTE => $this->route(RequestAttribute::PHOTO_ID_ATTRIBUTE),
			RequestAttribute::VERSION_ATTRIBUTE => $this->route(RequestAttribute::VERSION_ATTRIBUTE),
			RequestAttribute::SIZE_VARIANT_TOKEN_ATTRIBUTE => $this->route(RequestAttribute::SIZE_VARIANT_TOKEN_ATTRIBUTE),
		]);
	}

	protected function processValidatedValues(array $values, array $files): void
	{
		/** @var string $photo_id */
		$photo_id = $values[RequestAttribute::PHOTO_ID_ATTRIBUTE];
		$this->photo = Photo::query()->findOrFail($photo_id);
		$this->version = intval($values[RequestAttribute::VERSION_ATTRIBUTE]);
		$name = $values[RequestAttribute::SIZE_VARIANT_TOKEN_ATTRIBUTE];
		$this->size_variant_type = collect(SizeVariantType::cases())->first(fn (SizeVariantType $type): bool => $type->name() === $name);
	}

	/**
	 * Every type with a file: the placeholder is inline data.
	 *
	 * @return string[]
	 */
	private static function fileTypes(): array
	{
		return collect(SizeVariantType::cases())
			->reject(fn (SizeVariantType $type): bool => $type === SizeVariantType::PLACEHOLDER)
			->map(fn (SizeVariantType $type): string => $type->name())
			->values()
			->all();
	}
}
