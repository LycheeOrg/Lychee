<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Mcp\Tools;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tool;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Base class of the Lychee MCP tools (Feature 125, FR-125-10).
 *
 * Client-side failures (Lychee exceptions with a 4xx status, missing models)
 * become tool error results carrying their message, so the model can react.
 * Anything else is rethrown: `laravel/mcp` reports it and answers with a
 * generic message (the real one only with `APP_DEBUG`). Validation errors
 * are turned into tool errors by `laravel/mcp` itself.
 */
abstract class BaseTool extends Tool
{
	/**
	 * @throws \Throwable
	 */
	final public function handle(Request $request): Response|ResponseFactory
	{
		try {
			return $this->run($request);
		} catch (\Throwable $e) {
			$error = self::toToolError($e);
			if ($error === null) {
				throw $e;
			}

			return $error;
		}
	}

	/**
	 * Run the tool for the current user.
	 */
	abstract protected function run(Request $request): Response|ResponseFactory;

	/**
	 * The tool error for a client-side failure, `null` for anything else.
	 */
	public static function toToolError(\Throwable $e): ?Response
	{
		return match (true) {
			$e instanceof ModelNotFoundException => Response::error('Not found: ' . $e->getMessage()),
			$e instanceof HttpExceptionInterface && $e->getStatusCode() < 500 => Response::error($e->getMessage()),
			default => null,
		};
	}
}
