<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Http\Requests\C2pa;

use App\Constants\PhotoAlbum as PA;
use App\Contracts\Http\Requests\HasAbstractAlbum;
use App\Contracts\Http\Requests\RequestAttribute;
use App\Contracts\Models\AbstractAlbum;
use App\Http\Requests\BaseApiRequest;
use App\Models\Album;
use App\Models\User;
use App\Policies\AlbumPolicy;
use App\Rules\AlbumIDRule;
use App\Rules\RandomIDRule;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Request for the Content Credentials of a photo of an album (Feature 138,
 * FR-138-11).
 *
 * Works with ids, as {@see \App\Http\Requests\Lightroom\GetLightroomEditRequest}:
 * the photo is never loaded; the album only for the access check, lean, and
 * not at all for admins. For everyone else the photo must be listed in the
 * album, so its credentials are only read through an album the user may
 * open. In an album without owner the `owner` level means the photo owner,
 * which the policy checks from the photo id (FR-138-09).
 */
class GetC2paRequest extends BaseApiRequest implements HasAbstractAlbum
{
	/** `null` for admins, who skip the album checks. */
	public protected(set) ?AbstractAlbum $album = null;
	public protected(set) string $album_id;
	public protected(set) string $photo_id;

	/**
	 * {@inheritDoc}
	 */
	public function authorize(): bool
	{
		return config('features.v8') === true &&
			Gate::check(AlbumPolicy::CAN_SEE_C2PA, [AbstractAlbum::class, $this->album, $this->photo_id]) &&
			($this->album === null || $this->isListedIn($this->album));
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
		$this->album_id = $album_id;

		/** @var string $photo_id */
		$photo_id = $values[RequestAttribute::PHOTO_ID_ATTRIBUTE];
		$this->photo_id = $photo_id;

		/** @var User|null $user */
		$user = Auth::user();
		if ($user?->may_administrate !== true) {
			$this->album = $this->album_factory->findAbstractAlbumForAccessCheckOrFail($album_id);
		}
	}

	private function isListedIn(AbstractAlbum $album): bool
	{
		if ($album instanceof Album) {
			return DB::table(PA::PHOTO_ALBUM)
				->where(PA::ALBUM_ID, '=', $album->id)
				->where(PA::PHOTO_ID, '=', $this->photo_id)
				->exists();
		}

		return $album->photos()->whereKey($this->photo_id)->exists();
	}
}
