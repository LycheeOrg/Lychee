<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Exceptions;

use Symfony\Component\HttpFoundation\Response;

/**
 * MagicLinkDisabledException.
 *
 * Returns status code 403 (Forbidden): magic link login is not active (Feature 130, FR-130-01).
 */
class MagicLinkDisabledException extends BaseLycheeException
{
	public function __construct()
	{
		parent::__construct(Response::HTTP_FORBIDDEN, 'Magic link login is not available');
	}
}
