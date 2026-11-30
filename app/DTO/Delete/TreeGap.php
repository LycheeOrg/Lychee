<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\DTO\Delete;

/**
 * The nested set bounds of a deleted album: the gap to be closed in the tree
 * once the album rows are gone.
 */
final class TreeGap
{
	public function __construct(
		public readonly int $lft,
		public readonly int $rgt,
	) {
	}
}
