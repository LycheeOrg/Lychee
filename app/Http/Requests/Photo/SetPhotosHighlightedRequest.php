<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Http\Requests\Photo;

use App\Constants\PhotoAlbum as PA;
use App\Contracts\Http\Requests\HasPhotos;
use App\Contracts\Http\Requests\RequestAttribute;
use App\Http\Requests\BaseApiRequest;
use App\Http\Requests\Traits\Authorize\AuthorizeCanHighlightPhotosTrait;
use App\Models\Album;
use App\Models\Photo;
use App\Rules\RandomIDRule;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Highlight photos in one album, or remove the highlight (Feature 129, FR-129-01).
 *
 * The album must be a regular album containing every given photo.
 */
class SetPhotosHighlightedRequest extends BaseApiRequest implements HasPhotos
{
	use AuthorizeCanHighlightPhotosTrait;

	/**
	 * @var Collection<int,Photo>
	 */
	public protected(set) Collection $photos;

	public protected(set) Album $album;

	public const IS_HIGHLIGHTED_ATTRIBUTE = 'is_highlighted';

	public protected(set) bool $is_highlighted = false;

	/**
	 * {@inheritDoc}
	 */
	public function rules(): array
	{
		return [
			RequestAttribute::ALBUM_ID_ATTRIBUTE => ['required', new RandomIDRule(false)],
			RequestAttribute::PHOTO_IDS_ATTRIBUTE => 'required|array|min:1',
			RequestAttribute::PHOTO_IDS_ATTRIBUTE . '.*' => ['required', new RandomIDRule(false)],
			RequestAttribute::IS_HIGHLIGHTED_ATTRIBUTE => 'required|boolean',
		];
	}

	/**
	 * {@inheritDoc}
	 *
	 * @throws ValidationException when the album is not a regular album holding every photo
	 */
	protected function processValidatedValues(array $values, array $files): void
	{
		/** @var array<int,string> $photos_ids */
		$photos_ids = array_values(array_unique($values[RequestAttribute::PHOTO_IDS_ATTRIBUTE]));
		$this->album = self::regularAlbumHolding($values[RequestAttribute::ALBUM_ID_ATTRIBUTE], $photos_ids);
		$this->photos = Photo::query()->findOrFail($photos_ids);
		$this->is_highlighted = static::toBoolean($values[RequestAttribute::IS_HIGHLIGHTED_ATTRIBUTE]);
	}

	/**
	 * The regular album named by `$album_id`, provided it contains every photo.
	 *
	 * @param string[] $photo_ids
	 *
	 * @throws ValidationException
	 */
	public static function regularAlbumHolding(string $album_id, array $photo_ids): Album
	{
		$album = Album::query()->with(['access_permissions'])->find($album_id);
		if ($album === null) {
			throw ValidationException::withMessages([RequestAttribute::ALBUM_ID_ATTRIBUTE => 'The album must be a regular album.']);
		}

		$linked = DB::table(PA::PHOTO_ALBUM)->where(PA::ALBUM_ID, '=', $album_id)->whereIn(PA::PHOTO_ID, $photo_ids)->count();
		if ($linked !== count($photo_ids)) {
			throw ValidationException::withMessages([RequestAttribute::PHOTO_IDS_ATTRIBUTE => 'Every photo must be in the album.']);
		}

		return $album;
	}
}
