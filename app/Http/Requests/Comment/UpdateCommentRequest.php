<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Http\Requests\Comment;

use App\Actions\Comment\CommentAuthorship;
use App\Contracts\Http\Requests\RequestAttribute;
use App\Contracts\Models\AbstractAlbum;
use App\Http\Requests\BaseApiRequest;
use App\Models\AlbumComment;
use App\Models\User;
use App\Policies\AlbumPolicy;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

/**
 * `PATCH /Comment` (Feature 133, FR-133-13, DO-133-06): the logged-in author
 * changes the content of their comment while they may still comment in its
 * album (D14). Nobody else does, admins included (N8).
 */
class UpdateCommentRequest extends BaseApiRequest
{
	public protected(set) AlbumComment $comment;
	public protected(set) AbstractAlbum $album;
	public protected(set) string $comment_content;

	/**
	 * {@inheritDoc}
	 */
	public function authorize(): bool
	{
		/** @var User|null $user */
		$user = Auth::user();

		return config('features.v8') === true &&
			CommentAuthorship::mayChange($user, $this->comment) &&
			Gate::check(AlbumPolicy::CAN_COMMENT, [AbstractAlbum::class, $this->album]);
	}

	/**
	 * {@inheritDoc}
	 */
	public function rules(): array
	{
		return [
			RequestAttribute::COMMENT_ID_ATTRIBUTE => ['required', 'integer', 'min:1'],
			RequestAttribute::COMMENT_CONTENT_ATTRIBUTE => ['required', 'string', 'max:' . StoreCommentRequest::MAX_CONTENT_LENGTH],
		];
	}

	/**
	 * {@inheritDoc}
	 */
	protected function processValidatedValues(array $values, array $files): void
	{
		$this->comment = AlbumComment::query()->findOrFail(intval($values[RequestAttribute::COMMENT_ID_ATTRIBUTE]));
		$this->album = $this->album_factory->findAbstractAlbumForAccessCheckOrFail($this->comment->album_id);
		$this->comment_content = $values[RequestAttribute::COMMENT_CONTENT_ATTRIBUTE];
	}
}
