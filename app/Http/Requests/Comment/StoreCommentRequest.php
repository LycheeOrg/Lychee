<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Http\Requests\Comment;

use App\Constants\PhotoAlbum as PA;
use App\Contracts\Http\Requests\HasAbstractAlbum;
use App\Contracts\Http\Requests\RequestAttribute;
use App\Contracts\Models\AbstractAlbum;
use App\Http\Requests\BaseApiRequest;
use App\Policies\AlbumPolicy;
use App\Rules\RandomIDRule;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * `POST /Comment` (Feature 133, FR-133-05, DO-133-03).
 *
 * The album must be a regular album and the photo, when given, one of its
 * photos (FR-133-06); a guest gives a name, a logged-in user does not
 * (Q-133-09 A). Strings arrive trimmed (`TrimStrings`).
 */
class StoreCommentRequest extends BaseApiRequest implements HasAbstractAlbum
{
	public const MAX_CONTENT_LENGTH = 2000;
	public const MAX_GUEST_NAME_LENGTH = 50;

	public protected(set) ?AbstractAlbum $album = null;
	public protected(set) ?string $photo_id = null;
	public protected(set) string $comment_content;
	public protected(set) ?string $guest_name = null;

	/**
	 * {@inheritDoc}
	 */
	public function authorize(): bool
	{
		return config('features.v8') === true &&
			Gate::check(AlbumPolicy::CAN_COMMENT, [AbstractAlbum::class, $this->album]);
	}

	/**
	 * {@inheritDoc}
	 */
	public function rules(): array
	{
		return [
			RequestAttribute::ALBUM_ID_ATTRIBUTE => ['required', new RandomIDRule(false), Rule::exists('albums', 'id')],
			RequestAttribute::PHOTO_ID_ATTRIBUTE => ['sometimes', 'nullable', new RandomIDRule(true),
				Rule::exists(PA::PHOTO_ALBUM, PA::PHOTO_ID)->where(PA::ALBUM_ID, $this->albumIdInput())],
			RequestAttribute::COMMENT_CONTENT_ATTRIBUTE => ['required', 'string', 'max:' . self::MAX_CONTENT_LENGTH],
			RequestAttribute::COMMENT_GUEST_NAME_ATTRIBUTE => Auth::check() ?
				['prohibited'] :
				['required', 'string', 'max:' . self::MAX_GUEST_NAME_LENGTH],
		];
	}

	/**
	 * {@inheritDoc}
	 */
	protected function processValidatedValues(array $values, array $files): void
	{
		/** @var string $album_id */
		$album_id = $values[RequestAttribute::ALBUM_ID_ATTRIBUTE];
		$this->album = $this->album_factory->findAbstractAlbumForAccessCheckOrFail($album_id);
		$this->photo_id = $values[RequestAttribute::PHOTO_ID_ATTRIBUTE] ?? null;
		$this->comment_content = $values[RequestAttribute::COMMENT_CONTENT_ATTRIBUTE];
		$this->guest_name = $values[RequestAttribute::COMMENT_GUEST_NAME_ATTRIBUTE] ?? null;
	}

	private function albumIdInput(): string
	{
		$album_id = $this->input(RequestAttribute::ALBUM_ID_ATTRIBUTE);

		return is_string($album_id) ? $album_id : '';
	}
}
