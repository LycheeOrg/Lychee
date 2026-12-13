<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Http\Responses;

/**
 * The `X-Accel-Redirect` hand-over of Feature 127 (ADR-127-01).
 *
 * Lychee alone decides the header: the request's `X-Sendfile-Type` and
 * `X-Accel-Mapping` are never read. The web server maps the internal
 * location {@see self::PREFIX} to the filesystem root, removes the header
 * and sends the file.
 */
final class XAccelRedirect
{
	/** Internal location the web server maps to `/`. */
	public const string PREFIX = '/_lychee_files';

	/**
	 * Whether file responses are handed to the web server (FR-127-01).
	 */
	public static function isEnabled(): bool
	{
		return config('features.x-accel-redirect') === true;
	}

	/**
	 * `X-Accel-Redirect` value for an absolute path: the prefix, then each
	 * path segment percent-encoded, slashes kept (FR-127-02).
	 */
	public static function headerValue(string $absolute_path): string
	{
		return self::PREFIX . implode('/', array_map(rawurlencode(...), explode('/', $absolute_path)));
	}
}
