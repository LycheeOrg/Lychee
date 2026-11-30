<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Http\Requests\Album;

use App\Contracts\Http\Requests\HasCopyright;
use App\Contracts\Http\Requests\HasDateScrubber;
use App\Contracts\Http\Requests\HasDescription;
use App\Contracts\Http\Requests\HasIsAnd;
use App\Contracts\Http\Requests\HasIsPinned;
use App\Contracts\Http\Requests\HasPersonAlbum;
use App\Contracts\Http\Requests\HasPhotoLayout;
use App\Contracts\Http\Requests\HasPhotoSortingCriterion;
use App\Contracts\Http\Requests\HasTimelinePhoto;
use App\Contracts\Http\Requests\HasTitle;
use App\Contracts\Http\Requests\RequestAttribute;
use App\DTO\PhotoSortingCriterion;
use App\Enum\ColumnSortingPhotoType;
use App\Enum\OrderSortingType;
use App\Enum\PhotoLayoutType;
use App\Enum\TimelinePhotoGranularity;
use App\Http\Requests\BaseApiRequest;
use App\Http\Requests\Traits\Authorize\AuthorizeCanEditAlbumTrait;
use App\Http\Requests\Traits\HasIsAndTrait;
use App\Models\PersonAlbum;
use App\Rules\CopyrightRule;
use App\Rules\DescriptionRule;
use App\Rules\EnumRequireSupportRule;
use App\Rules\RandomIDRule;
use App\Rules\SlugRule;
use App\Rules\StringRequireSupportRule;
use App\Rules\TitleRule;
use Illuminate\Validation\Rules\Enum;
use Illuminate\Validation\ValidationException;

class UpdatePersonAlbumRequest extends BaseApiRequest implements HasPersonAlbum, HasTitle, HasDescription, HasPhotoSortingCriterion, HasCopyright, HasPhotoLayout, HasTimelinePhoto, HasDateScrubber, HasIsPinned, HasIsAnd
{
	use HasIsAndTrait;
	use AuthorizeCanEditAlbumTrait;

	public protected(set) ?string $title = null;
	public protected(set) ?string $description = null;
	public protected(set) ?string $copyright = null;

	/**
	 * @var bool|null the per-album date scrubber override; null follows the global setting
	 */
	public protected(set) ?bool $is_date_scrubber_enabled = null;
	public protected(set) bool $is_date_scrubber_enabled_provided = false;
	public protected(set) bool $is_pinned;

	public protected(set) ?PhotoSortingCriterion $photo_sorting_criterion = null;
	public protected(set) ?PhotoLayoutType $photo_layout = null;
	public protected(set) ?TimelinePhotoGranularity $photo_timeline = null;

	public protected(set) ?PersonAlbum $album = null;

	/** @var string[] */
	protected array $person_ids = [];

	/**
	 * {@inheritDoc}
	 */
	public function rules(): array
	{
		return [
			RequestAttribute::ALBUM_ID_ATTRIBUTE => ['required', new RandomIDRule(false)],
			RequestAttribute::TITLE_ATTRIBUTE => ['required', new TitleRule()],
			RequestAttribute::DESCRIPTION_ATTRIBUTE => ['present', new DescriptionRule()],
			RequestAttribute::PHOTO_SORTING_COLUMN_ATTRIBUTE => ['present', 'nullable', new Enum(ColumnSortingPhotoType::class)],
			RequestAttribute::PHOTO_SORTING_ORDER_ATTRIBUTE => [
				'required_with:' . RequestAttribute::PHOTO_SORTING_COLUMN_ATTRIBUTE,
				'nullable', new Enum(OrderSortingType::class),
			],
			'persons' => 'required|array|min:1',
			'persons.*' => 'required|string|exists:persons,id',
			RequestAttribute::COPYRIGHT_ATTRIBUTE => ['present', 'nullable', new CopyrightRule()],
			RequestAttribute::IS_PINNED_ATTRIBUTE => ['present', 'boolean'],
			RequestAttribute::ALBUM_PHOTO_LAYOUT => ['present', 'nullable', new Enum(PhotoLayoutType::class)],
			RequestAttribute::ALBUM_TIMELINE_PHOTO => ['present', 'nullable', new Enum(TimelinePhotoGranularity::class), new EnumRequireSupportRule(TimelinePhotoGranularity::class, [TimelinePhotoGranularity::DEFAULT, TimelinePhotoGranularity::DISABLED], $this->verify())],
			RequestAttribute::ALBUM_DATE_SCRUBBER => ['sometimes', 'nullable', 'boolean'],
			RequestAttribute::IS_AND_ATTRIBUTE => ['required', 'boolean'],
			RequestAttribute::SLUG_ATTRIBUTE => ['sometimes', 'nullable', new StringRequireSupportRule(null, $this->verify()), new SlugRule($this->input(RequestAttribute::ALBUM_ID_ATTRIBUTE))],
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

		if (!$album instanceof PersonAlbum) {
			throw ValidationException::withMessages([RequestAttribute::ALBUM_ID_ATTRIBUTE => 'album type not supported.']);
		}

		$this->album = $album;
		$this->title = $values[RequestAttribute::TITLE_ATTRIBUTE];
		$this->description = $values[RequestAttribute::DESCRIPTION_ATTRIBUTE];

		$slug = $values[RequestAttribute::SLUG_ATTRIBUTE] ?? null;
		$album->slug = ($slug !== '' ? $slug : null);

		$photo_column = ColumnSortingPhotoType::tryFrom($values[RequestAttribute::PHOTO_SORTING_COLUMN_ATTRIBUTE]);
		$photo_order = OrderSortingType::tryFrom($values[RequestAttribute::PHOTO_SORTING_ORDER_ATTRIBUTE]);

		$this->photo_sorting_criterion = $photo_column === null ?
			null :
			new PhotoSortingCriterion($photo_column->toColumnSortingType(), $photo_order);

		$this->photo_layout = PhotoLayoutType::tryFrom($values[RequestAttribute::ALBUM_PHOTO_LAYOUT]);
		$this->photo_timeline = TimelinePhotoGranularity::tryFrom($values[RequestAttribute::ALBUM_TIMELINE_PHOTO]);
		$this->is_date_scrubber_enabled_provided = array_key_exists(RequestAttribute::ALBUM_DATE_SCRUBBER, $values);
		$date_scrubber = $values[RequestAttribute::ALBUM_DATE_SCRUBBER] ?? null;
		$this->is_date_scrubber_enabled = $date_scrubber === null ? null : static::toBoolean($date_scrubber);
		$this->copyright = $values[RequestAttribute::COPYRIGHT_ATTRIBUTE];
		$this->is_pinned = static::toBoolean($values[RequestAttribute::IS_PINNED_ATTRIBUTE]);
		$this->person_ids = $values['persons'];
		$this->is_and = static::toBoolean($values[RequestAttribute::IS_AND_ATTRIBUTE]);
	}

	/**
	 * @return string[]
	 */
	public function personIds(): array
	{
		return $this->person_ids;
	}
}
