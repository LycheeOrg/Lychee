<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2027 LycheeOrg.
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
	public const int CHANGE_MINUTES = 10;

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
	 * The whole seconds left until {@see self::changeableUntil()}, 0 once it
	 * has passed. v8 counts them down on its own clock (Q-133-15 A).
	 */
	public static function secondsLeft(AlbumComment $comment): int
	{
		return max(0, (int) floor(Carbon::now()->diffInSeconds(self::changeableUntil($comment), false)));
	}

	/**
	 * An edit does not move it: it counts from the post.
	 */
	public static function changeableUntil(AlbumComment $comment): Carbon
	{
		return $comment->created_at->copy()->addMinutes(self::CHANGE_MINUTES);
	}
}
