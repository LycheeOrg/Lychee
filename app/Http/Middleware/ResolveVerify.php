<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use LycheeVerify\Contract\VerifyInterface;

class ResolveVerify
{
	public function handle(Request $request, \Closure $next): mixed
	{
		// ResolveConfigs (just before) leaves `configs` unset when the
		// instance is not installed yet: there is no license to verify.
		if (!$request->attributes->has('configs')) {
			return $next($request);
		}

		// Compute ONCE
		$verify = $this->resolveVerify($request);

		// Store for the lifetime of THIS request
		$request->attributes->set('verify', $verify);

		return $next($request);
	}

	/**
	 * The request's scoped instance (AppServiceProvider): the one a
	 * constructor may already hold, built now otherwise.
	 */
	protected function resolveVerify(Request $request): VerifyInterface
	{
		return resolve(VerifyInterface::class);
	}
}
