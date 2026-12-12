<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\DTO;

use App\Enum\SizeVariantType;

/**
 * Space used by the size variants of one type, as computed by
 * {@link \App\Actions\Statistics\Spaces}.
 */
final readonly class SizeVariantSpace
{
	/**
	 * @param SizeVariantType $type the size variant type
	 * @param int             $size bytes used by the size variants of that type
	 */
	public function __construct(
		public SizeVariantType $type,
		public int $size,
	) {
	}
}
