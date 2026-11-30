<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Sitemap;

use App\DTO\SitemapEntry;
use App\DTO\SitemapRow;

/**
 * `<url>` entries of the sitemap (Feature 117, FR-117-06, FR-117-12).
 *
 * The gallery root comes first, without `<lastmod>`, then one entry per album
 * in the order given. An album is addressed by its slug when it has one.
 * The `sitemap` view writes them as XML (FR-117-07).
 */
final class SitemapEntries
{
	public function __construct(
		private readonly SitemapLastmod $lastmod,
	) {
	}

	/**
	 * @param string                  $root_url  absolute URL of the gallery root
	 * @param \Closure(string):string $album_url absolute URL of an album from its slug or ID
	 * @param list<SitemapRow>        $rows      albums to list, in tree order
	 * @param int                     $now       generation time (unix timestamp)
	 *
	 * @return list<SitemapEntry>
	 */
	public function build(string $root_url, \Closure $album_url, array $rows, int $now): array
	{
		$entries = [new SitemapEntry($root_url)];
		foreach ($rows as $row) {
			$entries[] = new SitemapEntry(
				$album_url($row->key()),
				$this->lastmod->compute($row, $now),
			);
		}

		return $entries;
	}
}
