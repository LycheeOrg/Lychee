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
 * IncorrectSecurityAnswerException.
 *
 * The answer given in the contact form does not match the configured
 * security question.
 * Returns status code 422 (Unprocessable entity) to an HTTP client.
 */
class IncorrectSecurityAnswerException extends BaseLycheeException
{
	public const DEFAULT_MESSAGE = 'Incorrect answer to the security question.';

	public function __construct(string $message = self::DEFAULT_MESSAGE, ?\Throwable $previous = null)
	{
		parent::__construct(Response::HTTP_UNPROCESSABLE_ENTITY, $message, $previous);
	}
}
