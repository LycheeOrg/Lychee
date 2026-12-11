<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\DTO;

/**
 * The `_lft` and `_rgt` bounds of an album in the nested set: the range that
 * holds the album and all its descendants.
 */
final class NestedSetRange
{
	public function __construct(
		public readonly int $lft,
		public readonly int $rgt,
	) {
	}
}
