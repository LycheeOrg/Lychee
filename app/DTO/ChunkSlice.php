<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\DTO;

/**
 * Value object representing a slice of the photo set for chunked ZIP download.
 */
readonly class ChunkSlice
{
	public function __construct(
		public int $offset,
		public int $limit,
		public int $chunk,
	) {
	}
}
