<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\DTO;

/**
 * One `<url>` of the sitemap (Feature 117, FR-117-06, FR-117-12).
 */
final readonly class SitemapEntry
{
	/**
	 * @param string      $loc     absolute URL, unescaped (the `sitemap` view escapes it)
	 * @param string|null $lastmod W3C datetime in UTC, or null to leave out `<lastmod>`
	 */
	public function __construct(
		public string $loc,
		public ?string $lastmod = null,
	) {
	}
}
