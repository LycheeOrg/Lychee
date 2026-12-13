<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Exceptions\AiVision;

use App\Exceptions\BaseLycheeException;
use Symfony\Component\HttpFoundation\Response;

/**
 * DifferentPersonAlreadyClaimedException.
 *
 * Thrown when a user tries to claim a Person while already being linked to a different Person.
 * A user may be linked to at most one Person.
 *
 * Returns status code 409 (Conflict) to an HTTP client.
 */
class DifferentPersonAlreadyClaimedException extends BaseLycheeException
{
	public function __construct()
	{
		parent::__construct(Response::HTTP_CONFLICT, 'You have already claimed a different person.');
	}
}
