<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\DTO;

/**
 * Immutable DTO representing a single GitHub Security Advisory that
 * affects the running Lychee version.
 */
readonly class SecurityAdvisory
{
	public function __construct(
		public ?string $cve_id,
		public string $ghsa_id,
		public string $summary,
		public ?float $cvss_score,
		public ?string $cvss_vector,
		public string $affected_version_range,
	) {
	}
}
