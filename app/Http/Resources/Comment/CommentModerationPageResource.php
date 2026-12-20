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
 * A page of the admin comment listing, newest first (Feature 133, FR-133-12).
 */
#[TypeScript()]
class CommentModerationPageResource extends Data
{
	/**
	 * @param CommentModerationItemResource[] $items
	 */
	public function __construct(
		#[LiteralTypeScriptType('App.Http.Resources.Comment.CommentModerationItemResource[]')]
		public array $items,
		public int $current_page,
		public int $last_page,
		public int $total,
	) {
	}
}
