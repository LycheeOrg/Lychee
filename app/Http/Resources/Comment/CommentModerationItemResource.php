<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Http\Resources\Comment;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * A row of the admin comment listing (Feature 133, FR-133-12): the comment
 * and the title of its album.
 */
#[TypeScript()]
class CommentModerationItemResource extends Data
{
	public function __construct(
		public CommentResource $comment,
		public string $album_title,
	) {
	}
}
