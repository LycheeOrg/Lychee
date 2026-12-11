<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\DTO;

/**
 * The database engine Lychee runs on, as reported in the diagnostics.
 */
final class DatabaseVersion
{
	/**
	 * @param string $type    the engine name, e.g. `MySQL`, `SQLite` or `PostgreSQL`
	 * @param string $version the version reported by the engine, or `unknown`
	 */
	public function __construct(
		public readonly string $type,
		public readonly string $version,
	) {
	}
}
