<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\DTO;

/**
 * One `<url>` of the sitemap (Feature 117, FR-117-06, FR-117-12; Feature 141, FR-141-06).
 */
final readonly class SitemapEntry
{
	/**
	 * @param string      $loc     absolute URL, unescaped (the `sitemap` view escapes it)
	 * @param string|null $lastmod W3C datetime in UTC, or null to leave out `<lastmod>`
	 * @param string|null $image   absolute URL of the image, unescaped, or null to leave out `<image:image>`
	 */
	public function __construct(
		public string $loc,
		public ?string $lastmod = null,
		public ?string $image = null,
	) {
	}
}
