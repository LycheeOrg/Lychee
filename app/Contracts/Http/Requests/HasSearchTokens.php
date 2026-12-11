<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Contracts\Http\Requests;

use App\DTO\Search\SearchToken;

/**
 * Request contract for endpoints that carry parsed search tokens.
 */
interface HasSearchTokens
{
	/**
	 * @var SearchToken[]
	 */
	public array $tokens { get; }
}
