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
 * PersonAlreadyClaimedException.
 *
 * Thrown when a user tries to claim a Person which is already linked to another user.
 *
 * Returns status code 409 (Conflict) to an HTTP client.
 */
class PersonAlreadyClaimedException extends BaseLycheeException
{
	public function __construct()
	{
		parent::__construct(Response::HTTP_CONFLICT, 'This person is already claimed by another user.');
	}
}
