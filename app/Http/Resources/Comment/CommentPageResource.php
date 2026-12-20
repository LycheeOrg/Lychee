<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Http\Resources\Comment;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * A page of album comments, oldest first (Feature 133, FR-133-07, D5).
 * `next_cursor` loads the older page; `null` when there is none.
 */
#[TypeScript()]
class CommentPageResource extends Data
{
	/**
	 * @param CommentResource[] $comments
	 */
	public function __construct(
		#[LiteralTypeScriptType('App.Http.Resources.Comment.CommentResource[]')]
		public array $comments,
		public ?int $next_cursor,
	) {
	}
}
