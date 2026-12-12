<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Contracts\Http;

use App\Contracts\Exceptions\InternalLycheeException;

interface MiddlewareCheck
{
	/**
	 * @throws InternalLycheeException
	 */
	public function assert(): bool;
}
