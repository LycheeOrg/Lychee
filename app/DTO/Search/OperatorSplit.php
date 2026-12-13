<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\DTO\Search;

/**
 * A token value split into its leading comparison operator and the rest.
 *
 * Examples:
 *   ">=2024-01-01" → operator=">=", value="2024-01-01"
 *   "landscape"    → operator=null, value="landscape"
 */
final readonly class OperatorSplit
{
	/**
	 * @param string|null $operator "<", "<=", ">", ">=", "=", or null when the string starts with none of them
	 * @param string      $value    the string after the operator
	 */
	public function __construct(
		public ?string $operator,
		public string $value,
	) {
	}
}
