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
 * Feature 134 (FR-134-20, Q-134-21 B): a file uploaded as a new version is
 * not of the photo's media kind (image, video or other).
 */
class VersionMediaKindException extends BaseLycheeException
{
	public function __construct()
	{
		parent::__construct(Response::HTTP_UNPROCESSABLE_ENTITY, 'A new version must be of the same media kind as the photo.');
	}
}
