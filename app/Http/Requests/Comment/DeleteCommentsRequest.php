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
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

/**
 * `DELETE /Comment` (Feature 133, FR-133-10, DO-133-04): 1 … 500 comments
 * (D12). Admins delete any stored comment, whatever the switches (D20); a
 * logged-in author deletes their own while they may still comment in the
 * album. Every id must pass, else nothing is deleted.
 */
class DeleteCommentsRequest extends BaseApiRequest
{
	public const MAX_IDS = 500;

	/** @var Collection<int,AlbumComment> */
	public protected(set) Collection $comments;

	/**
	 * {@inheritDoc}
	 */
	public function authorize(): bool
	{
		/** @var User|null $user */
		$user = Auth::user();
		if (config('features.v8') !== true || $user === null) {
			return false;
		}

		if ($user->may_administrate) {
			return true;
		}

		return $this->comments->every(fn (AlbumComment $comment): bool => CommentAuthorship::isAuthor($user, $comment)) &&
			$this->comments->pluck('album_id')->unique()->every(fn (string $album_id): bool => Gate::check(
				AlbumPolicy::CAN_COMMENT,
				[AbstractAlbum::class, $this->album_factory->findAbstractAlbumForAccessCheckOrFail($album_id)],
			));
	}

	/**
	 * {@inheritDoc}
	 */
	public function rules(): array
	{
		return [
			RequestAttribute::COMMENT_IDS_ATTRIBUTE => ['required', 'array', 'min:1', 'max:' . self::MAX_IDS],
			RequestAttribute::COMMENT_IDS_ATTRIBUTE . '.*' => ['required', 'integer', 'distinct', 'exists:album_comments,id'],
		];
	}

	/**
	 * {@inheritDoc}
	 */
	protected function processValidatedValues(array $values, array $files): void
	{
		/** @var int[] $ids */
		$ids = array_map('intval', $values[RequestAttribute::COMMENT_IDS_ATTRIBUTE]);
		$this->comments = AlbumComment::query()->whereIn('id', $ids)->get(['id', 'album_id', 'user_id']);
	}
}
