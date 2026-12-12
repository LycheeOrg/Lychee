<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\DTO;

/**
 * Result of {@link \App\Services\TitleSplitter::split()}: the case-folded
 * sortable prefix of a title and its trailing numeric suffix, which
 * defaults to `0` when the title has none.
 */
readonly class TitleSplitResult
{
	public function __construct(
		public string $base,
		public int $index,
	) {
	}
}
