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
 * ConsentRequiredException.
 *
 * The contact form requires consent to the privacy policy and it was not
 * given.
 * Returns status code 422 (Unprocessable entity) to an HTTP client.
 */
class ConsentRequiredException extends BaseLycheeException
{
	public const DEFAULT_MESSAGE = 'You must agree to the privacy policy.';

	public function __construct(string $message = self::DEFAULT_MESSAGE, ?\Throwable $previous = null)
	{
		parent::__construct(Response::HTTP_UNPROCESSABLE_ENTITY, $message, $previous);
	}
}
