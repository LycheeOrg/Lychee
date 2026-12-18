<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Actions\Comment;

use App\Models\AlbumComment;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * Feature 133 (D13, D14): only a logged-in author owns a comment; guest
 * comments have no owner. The author edits and deletes it during the
 * minutes after posting it (D23).
 */
final class CommentAuthorship
{
	public const CHANGE_MINUTES = 10;

	public static function isAuthor(?User $user, AlbumComment $comment): bool
	{
		return $user !== null && $comment->user_id !== null && $comment->user_id === $user->id;
	}

	/**
	 * The author, until {@see self::changeableUntil()}.
	 */
	public static function mayChange(?User $user, AlbumComment $comment): bool
	{
		return self::isAuthor($user, $comment) && Carbon::now()->lessThan(self::changeableUntil($comment));
	}

	/**
	 * An edit does not move it: it counts from the post.
	 */
	public static function changeableUntil(AlbumComment $comment): Carbon
	{
		return $comment->created_at->copy()->addMinutes(self::CHANGE_MINUTES);
	}
}
