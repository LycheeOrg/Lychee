<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Http\Requests\Lightroom;

use App\Constants\PhotoAlbum as PA;
use App\Contracts\Http\Requests\HasAbstractAlbum;
use App\Contracts\Http\Requests\HasPhoto;
use App\Contracts\Http\Requests\RequestAttribute;
use App\Contracts\Models\AbstractAlbum;
use App\Http\Requests\BaseApiRequest;
use App\Models\Album;
use App\Models\Photo;
use App\Rules\AlbumIDRule;
use App\Rules\RandomIDRule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * A photo of an album, for the Lightroom endpoints (Feature 131, FR-131-10,
 * FR-131-11): `/Albums/{album_id}/{photo_id}/…`.
 *
 * The photo must be listed in the album: a `photo_album` row for a regular
 * album, the album's own photo query otherwise (smart, tag and person
 * albums). The ability checked is the subclass's.
 */
abstract class AbstractLightroomRequest extends BaseApiRequest implements HasAbstractAlbum, HasPhoto
{
	public protected(set) ?AbstractAlbum $album = null;
	public protected(set) ?Photo $photo = null;

	/** The {@see \App\Policies\AlbumPolicy} ability the user needs. */
	abstract protected function ability(): string;

	/**
	 * {@inheritDoc}
	 */
	public function authorize(): bool
	{
		return config('features.v8') === true &&
			Gate::check($this->ability(), [AbstractAlbum::class, $this->album, $this->photo]) &&
			$this->isListedInAlbum();
	}

	/**
	 * {@inheritDoc}
	 */
	public function rules(): array
	{
		return [
			RequestAttribute::ALBUM_ID_ATTRIBUTE => ['required', new AlbumIDRule(false)],
			RequestAttribute::PHOTO_ID_ATTRIBUTE => ['required', new RandomIDRule(false)],
		];
	}

	/**
	 * {@inheritDoc}
	 */
	protected function prepareForValidation(): void
	{
		/** @disregard */
		$this->merge([
			RequestAttribute::ALBUM_ID_ATTRIBUTE => $this->route(RequestAttribute::ALBUM_ID_ATTRIBUTE),
			RequestAttribute::PHOTO_ID_ATTRIBUTE => $this->route(RequestAttribute::PHOTO_ID_ATTRIBUTE),
		]);
	}

	/**
	 * {@inheritDoc}
	 */
	protected function processValidatedValues(array $values, array $files): void
	{
		/** @var string $album_id */
		$album_id = $values[RequestAttribute::ALBUM_ID_ATTRIBUTE];
		$this->album = $this->album_factory->findAbstractAlbumOrFail($album_id, false);

		/** @var string $photo_id */
		$photo_id = $values[RequestAttribute::PHOTO_ID_ATTRIBUTE];
		$this->photo = Photo::query()->findOrFail($photo_id);
	}

	private function isListedInAlbum(): bool
	{
		if ($this->album === null || $this->photo === null) {
			return false;
		}

		if ($this->album instanceof Album) {
			return DB::table(PA::PHOTO_ALBUM)
				->where(PA::ALBUM_ID, '=', $this->album->id)
				->where(PA::PHOTO_ID, '=', $this->photo->id)
				->exists();
		}

		return $this->album->photos()->whereKey($this->photo->id)->exists();
	}
}
