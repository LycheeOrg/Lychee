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
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * `GET /Albums/{album_id}/comments` (Feature 133, FR-133-07).
 *
 * The album must be a regular album (422 otherwise, FR-133-04) and the
 * photo, when given, one of its photos (422). The album is loaded lean,
 * for the access check.
 */
class GetAlbumCommentsRequest extends BaseApiRequest implements HasAbstractAlbum
{
	public protected(set) ?AbstractAlbum $album = null;
	public protected(set) ?string $photo_id = null;
	public protected(set) bool $without_photo = false;
	public protected(set) ?int $cursor = null;

	/**
	 * {@inheritDoc}
	 */
	public function authorize(): bool
	{
		return config('features.v8') === true &&
			Gate::check(AlbumPolicy::CAN_READ_COMMENTS, [AbstractAlbum::class, $this->album]);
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
			RequestAttribute::COMMENT_WITHOUT_PHOTO_ATTRIBUTE => ['sometimes', 'boolean'],
			RequestAttribute::COMMENT_CURSOR_ATTRIBUTE => ['sometimes', 'integer', 'min:1'],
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
		]);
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
		$this->without_photo = static::toBoolean($values[RequestAttribute::COMMENT_WITHOUT_PHOTO_ATTRIBUTE] ?? false);
		$cursor = $values[RequestAttribute::COMMENT_CURSOR_ATTRIBUTE] ?? null;
		$this->cursor = $cursor === null ? null : intval($cursor);
	}

	private function albumIdInput(): string
	{
		$album_id = $this->input(RequestAttribute::ALBUM_ID_ATTRIBUTE);

		return is_string($album_id) ? $album_id : '';
	}
}
