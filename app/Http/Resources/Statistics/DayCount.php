<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Http\Resources\Statistics;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript()]
class DayCount extends Data
{
	/**
	 * @param string $date  of the count
	 * @param int    $count number
	 */
	public function __construct(
		public string $date,
		public int $count,
	) {
	}
}
