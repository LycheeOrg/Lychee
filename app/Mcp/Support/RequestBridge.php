<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Mcp\Support;

use App\Exceptions\UnauthenticatedException;
use App\Exceptions\UnauthorizedException;
use App\Http\Requests\BaseApiRequest;
use Illuminate\Routing\Redirector;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * Runs a REST route's request class on MCP tool arguments (Feature 125,
 * NFR-125-01, ADR-125-01).
 *
 * The tool arguments become the request input (argument names are the
 * `RequestAttribute` keys) and, when scalar, route parameters too (some
 * requests read their id from the URL), then `validateResolved()` validates them and
 * authorizes the current user exactly as the REST route does. The tool
 * reads the processed values from the returned request.
 */
final class RequestBridge
{
	/**
	 * Request attributes set by the `ResolveConfigs` and `ResolveVerify`
	 * middleware, read by the `configs()` and `verify()` request macros.
	 */
	private const array SHARED_ATTRIBUTES = ['configs', 'verify'];

	/**
	 * @template T of BaseApiRequest
	 *
	 * @param class-string<T>     $request_class
	 * @param array<string,mixed> $input
	 *
	 * @return T
	 *
	 * @throws ValidationException
	 * @throws UnauthorizedException
	 * @throws UnauthenticatedException
	 */
	public static function resolve(string $request_class, array $input): BaseApiRequest
	{
		/** @var T $request */
		$request = $request_class::create('/', 'POST', $input);
		$request->setContainer(app());
		$request->setRedirector(app(Redirector::class));
		$request->setUserResolver(fn (?string $guard = null) => Auth::guard($guard)->user());
		$request->setRouteResolver(fn (): Route => self::routeFor($request, $input));

		$current = request();
		foreach (self::SHARED_ATTRIBUTES as $attribute) {
			if ($current->attributes->has($attribute)) {
				$request->attributes->set($attribute, $current->attributes->get($attribute));
			}
		}

		$request->validateResolved();

		return $request;
	}

	/**
	 * A route whose parameters are the scalar arguments.
	 *
	 * @param array<string,mixed> $input
	 */
	private static function routeFor(BaseApiRequest $request, array $input): Route
	{
		$route = new Route(['POST'], '/', []);
		$route->bind($request);
		foreach ($input as $key => $value) {
			if (is_scalar($value)) {
				$route->setParameter($key, $value);
			}
		}

		return $route;
	}
}
