<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Http\Requests\Photo;

use App\Contracts\Http\Requests\HasDescription;
use App\Contracts\Http\Requests\HasFromAlbum;
use App\Contracts\Http\Requests\HasGpsEdit;
use App\Contracts\Http\Requests\HasLicense;
use App\Contracts\Http\Requests\HasPhoto;
use App\Contracts\Http\Requests\HasTags;
use App\Contracts\Http\Requests\HasTakenAt;
use App\Contracts\Http\Requests\HasTitle;
use App\Contracts\Http\Requests\HasUploadDate;
use App\Contracts\Http\Requests\RequestAttribute;
use App\Contracts\Models\AbstractAlbum;
use App\DTO\GpsEdit;
use App\Enum\LicenseType;
use App\Enum\WatermarkTone;
use App\Http\Requests\BaseApiRequest;
use App\Metadata\Extractor;
use App\Models\Photo;
use App\Policies\PhotoPolicy;
use App\Rules\AlbumIDRule;
use App\Rules\DescriptionRule;
use App\Rules\RandomIDRule;
use App\Rules\TitleRule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rules\Enum;
use Illuminate\Validation\ValidationException;

class EditPhotoRequest extends BaseApiRequest implements HasPhoto, HasTags, HasUploadDate, HasDescription, HasLicense, HasTitle, HasTakenAt, HasFromAlbum, HasGpsEdit
{
	/**
	 * @var string[]
	 */
	public protected(set) array $tags = [];

	public protected(set) ?string $title = null;
	public protected(set) ?string $description = null;
	public protected(set) LicenseType $license = LicenseType::NONE;

	public protected(set) ?Photo $photo = null;
	public protected(set) ?Carbon $upload_date = null;
	public protected(set) ?Carbon $taken_at = null;

	public protected(set) ?AbstractAlbum $from_album = null;

	/**
	 * Feature 082: the manual 360° flag, null when the request does not set it.
	 */
	public protected(set) ?bool $is_360 = null;

	/**
	 * Feature 140 (FR-140-09): the watermark tone, null when the request does not set it.
	 */
	public protected(set) ?WatermarkTone $watermark_tone = null;

	/**
	 * Feature 131: the position change, null when the request does not send
	 * `is_gps_modified` (FR-131-03, ADR-131-01).
	 */
	public protected(set) ?GpsEdit $gps_edit = null;

	/**
	 * {@inheritDoc}
	 */
	public function authorize(): bool
	{
		return Gate::check(PhotoPolicy::CAN_EDIT, $this->photo);
	}

	/**
	 * {@inheritDoc}
	 */
	public function rules(): array
	{
		return [
			RequestAttribute::PHOTO_ID_ATTRIBUTE => ['required', new RandomIDRule(false)],
			RequestAttribute::TITLE_ATTRIBUTE => ['required', new TitleRule()],
			RequestAttribute::DESCRIPTION_ATTRIBUTE => ['present', new DescriptionRule()],
			RequestAttribute::TAGS_ATTRIBUTE => ['present', 'array'],
			RequestAttribute::TAGS_ATTRIBUTE . '.*' => ['required', 'string', 'min:1'],
			RequestAttribute::LICENSE_ATTRIBUTE => ['required', new Enum(LicenseType::class)],
			RequestAttribute::UPLOAD_DATE_ATTRIBUTE => ['required', 'date'],
			RequestAttribute::TAKEN_DATE_ATTRIBUTE => ['nullable', 'date'],
			RequestAttribute::FROM_ID_ATTRIBUTE => ['present', new AlbumIDRule(true)],
			// Optional: the v7 frontend shares this endpoint and never sends it.
			RequestAttribute::IS_360_ATTRIBUTE => ['sometimes', 'boolean'],
			// Feature 140 (FR-140-09): optional, absent leaves the tone untouched.
			RequestAttribute::WATERMARK_TONE_ATTRIBUTE => ['sometimes', new Enum(WatermarkTone::class)],
			// Feature 131 (FR-131-03): optional, absent leaves the position untouched.
			// The values only count when the flag is true.
			RequestAttribute::IS_GPS_MODIFIED_ATTRIBUTE => ['sometimes', 'boolean'],
			RequestAttribute::LATITUDE_ATTRIBUTE => ['exclude_unless:' . RequestAttribute::IS_GPS_MODIFIED_ATTRIBUTE . ',true', 'nullable', 'required_with:' . RequestAttribute::LONGITUDE_ATTRIBUTE, 'numeric', 'between:-90,90'],
			RequestAttribute::LONGITUDE_ATTRIBUTE => ['exclude_unless:' . RequestAttribute::IS_GPS_MODIFIED_ATTRIBUTE . ',true', 'nullable', 'required_with:' . RequestAttribute::LATITUDE_ATTRIBUTE, 'numeric', 'between:-180,180'],
			RequestAttribute::ALTITUDE_ATTRIBUTE => ['exclude_unless:' . RequestAttribute::IS_GPS_MODIFIED_ATTRIBUTE . ',true', 'nullable', 'prohibited_if:' . RequestAttribute::LATITUDE_ATTRIBUTE . ',null', 'numeric', 'between:' . -Extractor::ABSOLUTE_ALTITUDE_BOUNDS . ',' . Extractor::ABSOLUTE_ALTITUDE_BOUNDS],
		];
	}

	/**
	 * {@inheritDoc}
	 */
	protected function processValidatedValues(array $values, array $files): void
	{
		/** @var string $photo_id */
		$photo_id = $values[RequestAttribute::PHOTO_ID_ATTRIBUTE];

		$this->photo = Photo::query()
			->with(['size_variants', 'albums.access_permissions'])
			->findOrFail($photo_id);

		$this->title = $values[RequestAttribute::TITLE_ATTRIBUTE];
		$this->description = $values[RequestAttribute::DESCRIPTION_ATTRIBUTE];
		$this->tags = $values[RequestAttribute::TAGS_ATTRIBUTE];
		$this->upload_date = Carbon::parse($values[RequestAttribute::UPLOAD_DATE_ATTRIBUTE]);
		$this->license = LicenseType::tryFrom($values[RequestAttribute::LICENSE_ATTRIBUTE]);

		// We only set this one if it is not null
		if (isset($values[RequestAttribute::TAKEN_DATE_ATTRIBUTE])) {
			$this->taken_at = Carbon::parse($values[RequestAttribute::TAKEN_DATE_ATTRIBUTE]);
		}

		$this->from_album = $this->album_factory->findNullalbleAbstractAlbumOrFail($values[RequestAttribute::FROM_ID_ATTRIBUTE]);

		if (array_key_exists(RequestAttribute::IS_360_ATTRIBUTE, $values)) {
			$this->is_360 = self::toBoolean($values[RequestAttribute::IS_360_ATTRIBUTE]);
		}

		if (array_key_exists(RequestAttribute::WATERMARK_TONE_ATTRIBUTE, $values)) {
			$this->watermark_tone = WatermarkTone::from($values[RequestAttribute::WATERMARK_TONE_ATTRIBUTE]);
		}

		$this->gps_edit = array_key_exists(RequestAttribute::IS_GPS_MODIFIED_ATTRIBUTE, $values)
			? self::toGpsEdit($values)
			: null;

		if ($this->is_360 === true && $this->photo->isVideo()) {
			throw ValidationException::withMessages([RequestAttribute::IS_360_ATTRIBUTE => '360° videos are not supported.']);
		}
	}

	/**
	 * @param array<string,mixed> $values validated values, with `is_gps_modified` present
	 */
	private static function toGpsEdit(array $values): GpsEdit
	{
		return self::toBoolean($values[RequestAttribute::IS_GPS_MODIFIED_ATTRIBUTE])
			? GpsEdit::set(
				self::toNullableFloat($values[RequestAttribute::LATITUDE_ATTRIBUTE] ?? null),
				self::toNullableFloat($values[RequestAttribute::LONGITUDE_ATTRIBUTE] ?? null),
				self::toNullableFloat($values[RequestAttribute::ALTITUDE_ATTRIBUTE] ?? null),
			)
			: GpsEdit::reset();
	}

	private static function toNullableFloat(mixed $value): ?float
	{
		return $value === null ? null : (float) $value;
	}
}
