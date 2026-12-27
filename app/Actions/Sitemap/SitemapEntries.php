<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Sitemap;

use App\DTO\SitemapEntry;
use App\DTO\SitemapPhotoRow;
use App\DTO\SitemapRow;

/**
 * `<url>` entries of the sitemap (Feature 117, FR-117-06, FR-117-12).
 *
 * The gallery root comes first, without `<lastmod>`, then one entry per album
 * in the order given. An album is addressed by its slug when it has one.
 * The photos follow (Feature 141, FR-141-05, FR-141-09).
 * The `sitemap` view writes them as XML (FR-117-07).
 */
final readonly class SitemapEntries
{
	public function __construct(
		private SitemapLastmod $lastmod,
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

	/**
	 * @param \Closure(string,string):string            $photo_url absolute URL of a photo from its album's slug or ID and its own ID
	 * @param (\Closure(SitemapPhotoRow):(string|null)) $image_url absolute URL of the photo's image, or null to list none
	 * @param list<SitemapPhotoRow>                     $rows      photos to list, in order
	 *
	 * @return list<SitemapEntry>
	 */
	public function photos(\Closure $photo_url, \Closure $image_url, array $rows): array
	{
		return array_map(fn (SitemapPhotoRow $row): SitemapEntry => new SitemapEntry(
			$photo_url($row->album_key, $row->id),
			$this->lastmod->ofPhoto($row->updated_at),
			$image_url($row),
		), $rows);
	}
}
