<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Exceptions;

use App\Enum\MagicLinkRejection;
use Symfony\Component\HttpFoundation\Response;

/**
 * A magic sign-in link was refused (Feature 130, DO-130-03).
 *
 * Thrown by {@see \App\Services\Auth\MagicLinkSigner::check()} and by the
 * middleware's own checks, and caught by
 * {@see \App\Http\Middleware\LoginWithMagicLink}, which logs the reason and
 * redirects. Should it ever escape, it answers 401 without the reason.
 */
class MagicLinkRejectedException extends BaseLycheeException
{
	public function __construct(
		public readonly MagicLinkRejection $reason,
	) {
		parent::__construct(Response::HTTP_UNAUTHORIZED, 'Invalid sign-in link');
	}
}
