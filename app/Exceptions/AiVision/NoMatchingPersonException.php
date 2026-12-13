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
 * NoMatchingPersonException.
 *
 * Thrown when a selfie could not be resolved to a Person:
 * no face matched, the best match is below the confidence threshold,
 * or the matched face is not assigned to any Person.
 *
 * Returns status code 404 (Not found) to an HTTP client.
 */
class NoMatchingPersonException extends BaseLycheeException
{
	public const DEFAULT_MESSAGE = 'No matching person found for the selfie.';

	public function __construct(string $msg = self::DEFAULT_MESSAGE, ?\Throwable $previous = null)
	{
		parent::__construct(Response::HTTP_NOT_FOUND, $msg, $previous);
	}
}
