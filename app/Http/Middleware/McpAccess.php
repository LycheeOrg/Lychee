<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Http\Middleware;

use App\Exceptions\UnauthenticatedException;
use App\Exceptions\UnauthorizedException;
use App\Models\User;
use App\Policies\UserPolicy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets a request reach the MCP server only when it carries the API token of
 * a user who may use MCP (Feature 125, FR-125-03, FR-125-04).
 *
 * The `mcp` route group starts no session, so the token is the only way in.
 * It runs inside `laravel/mcp`'s `AddWwwAuthenticateHeader`, which adds the
 * `WWW-Authenticate` challenge to the 401.
 */
class McpAccess
{
	/**
	 * @throws UnauthenticatedException
	 * @throws UnauthorizedException
	 */
	public function handle(Request $request, \Closure $next): Response
	{
		if (Auth::user() === null) {
			throw new UnauthenticatedException('An API token is required');
		}

		if (!Gate::check(UserPolicy::CAN_USE_MCP, [User::class])) {
			throw new UnauthorizedException('This user may not use the MCP server');
		}

		return $next($request);
	}
}
