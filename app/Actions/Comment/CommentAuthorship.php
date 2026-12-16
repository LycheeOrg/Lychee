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

/**
 * Feature 133 (D13, D14): only a logged-in author owns a comment; guest
 * comments have no owner.
 */
final class CommentAuthorship
{
	public static function isAuthor(?User $user, AlbumComment $comment): bool
	{
		return $user !== null && $comment->user_id !== null && $comment->user_id === $user->id;
	}
}
