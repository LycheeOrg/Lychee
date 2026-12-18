<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Http\Resources\Comment;

use App\Actions\Comment\CommentAuthorship;
use App\Models\AlbumComment;
use App\Models\User;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One album comment as a reader receives it (Feature 133, DO-133-02).
 *
 * `author_name` is the guest's typed name, else the user's display name,
 * else their username for logged-in readers only; `null` tells v8 to show a
 * generic name (NFR-133-06). `is_own` marks the logged-in reader's own
 * comments, shown as end-side bubbles (D22). Only the logged-in author edits
 * (D14); the author and admins delete (FR-133-10, D13). The author does so
 * while they may still write in the album, as the PATCH and DELETE requests
 * check.
 */
#[TypeScript()]
class CommentResource extends Data
{
	public function __construct(
		public int $id,
		public string $album_id,
		public ?string $photo_id,
		public ?string $author_name,
		public bool $is_guest,
		public bool $is_own,
		public string $content,
		public string $created_at,
		public ?string $edited_at,
		public bool $can_edit,
		public bool $can_delete,
		/**
		 * D23, Q-133-15 A: the whole seconds left of the author's 10 minutes when
		 * the response is built, on the reader's own comments only. v8 counts
		 * them down from the moment the response arrives, whatever its clock.
		 */
		public ?int $changeable_seconds,
	) {
	}

	/**
	 * The comment's `user` relation must be loaded. `$may_comment`: the reader
	 * passes `AlbumPolicy::CAN_COMMENT` on the comment's album.
	 */
	public static function fromModel(AlbumComment $comment, ?User $reader, bool $may_comment): self
	{
		$is_guest = $comment->user_id === null;
		$is_author = CommentAuthorship::isAuthor($reader, $comment);
		$may_change = $may_comment && CommentAuthorship::mayChange($reader, $comment);

		return new self(
			id: $comment->id,
			album_id: $comment->album_id,
			photo_id: $comment->photo_id,
			author_name: self::authorName($comment, $reader),
			is_guest: $is_guest,
			is_own: $is_author,
			content: $comment->content,
			created_at: $comment->created_at->toIso8601String(),
			edited_at: $comment->edited_at?->toIso8601String(),
			can_edit: $may_change,
			can_delete: $may_change || $reader?->may_administrate === true,
			changeable_seconds: $is_author ? CommentAuthorship::secondsLeft($comment) : null,
		);
	}

	private static function authorName(AlbumComment $comment, ?User $reader): ?string
	{
		if ($comment->user_id === null) {
			return $comment->guest_name;
		}

		$display_name = $comment->user?->display_name;
		if ($display_name !== null && $display_name !== '') {
			return $display_name;
		}

		return $reader === null ? null : $comment->user?->username;
	}
}
