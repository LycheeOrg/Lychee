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
 * ClusterNotFoundException.
 *
 * Thrown when a face cluster does not exist, or has no unassigned,
 * non-dismissed faces accessible to the current user.
 *
 * Returns status code 404 (Not found) to an HTTP client.
 */
class ClusterNotFoundException extends BaseLycheeException
{
	public function __construct()
	{
		parent::__construct(Response::HTTP_NOT_FOUND, 'Cluster not found or has no qualifying faces.');
	}
}
