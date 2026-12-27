<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

/**
 * We don't care for unhandled exceptions in tests.
 * It is the nature of a test to throw an exception.
 * Without this suppression we had 100+ Linter warning in this file which
 * don't help anything.
 *
 * @noinspection PhpDocMissingThrowsInspection
 * @noinspection PhpUnhandledExceptionInspection
 */

namespace Tests\Unit\Actions\Sitemap;

use App\Actions\Sitemap\SitemapEntries;
use App\Actions\Sitemap\SitemapLastmod;
use App\DTO\SitemapEntry;
use App\DTO\SitemapPhotoRow;
use App\DTO\SitemapRow;
use Tests\AbstractTestCase;

/**
 * Feature 117 (FR-117-06, FR-117-12, S-117-02, S-117-07): `<url>` entries of the sitemap.
 */
class SitemapEntriesTest extends AbstractTestCase
{
	private const ROOT = 'https://example.com/gallery';
	/** 2026-11-22 12:00:00 UTC. */
	private const NOW = 1_795_348_800;

	private SitemapEntries $entries;
	private \Closure $album_url;

	protected function setUp(): void
	{
		parent::setUp();
		$this->entries = new SitemapEntries(new SitemapLastmod());
		$this->album_url = fn (string $id): string => self::ROOT . '/' . $id;
	}

	public function testEmptyGalleryListsTheRootOnly(): void
	{
		self::assertEquals(
			[new SitemapEntry(self::ROOT)],
			$this->entries->build(self::ROOT, $this->album_url, [], self::NOW),
		);
	}

	public function testRootFirstThenAlbumsInGivenOrder(): void
	{
		self::assertEquals([
			new SitemapEntry(self::ROOT),
			new SitemapEntry(self::ROOT . '/aaaaaaaaaaaaaaaaaaaaaaaa', '2026-01-02T03:04:05+00:00'),
			new SitemapEntry(self::ROOT . '/bbbbbbbbbbbbbbbbbbbbbbbb', '2026-03-04T05:06:07+00:00'),
		], $this->entries->build(self::ROOT, $this->album_url, [
			$this->row('aaaaaaaaaaaaaaaaaaaaaaaa', null, '2026-01-02 03:04:05', null),
			$this->row('bbbbbbbbbbbbbbbbbbbbbbbb', null, '2026-01-02 03:04:05', '2026-03-04 05:06:07'),
		], self::NOW));
	}

	public function testSlugIsPreferredOverId(): void
	{
		$entries = $this->entries->build(self::ROOT, $this->album_url, [
			$this->row('aaaaaaaaaaaaaaaaaaaaaaaa', 'summer-2026', '2026-01-02 03:04:05', null),
			$this->row('bbbbbbbbbbbbbbbbbbbbbbbb', '', '2026-01-02 03:04:05', null),
		], self::NOW);

		self::assertSame(self::ROOT . '/summer-2026', $entries[1]->loc);
		self::assertSame(self::ROOT . '/bbbbbbbbbbbbbbbbbbbbbbbb', $entries[2]->loc);
	}

	public function testLastmodIsNullWithoutDates(): void
	{
		$entries = $this->entries->build(self::ROOT, $this->album_url, [
			$this->row('aaaaaaaaaaaaaaaaaaaaaaaa', null, null, null),
		], self::NOW);

		self::assertNull($entries[1]->lastmod);
	}

	/**
	 * S-141-09, FR-141-09: one entry per photo, with the image when there is one.
	 */
	public function testPhotos(): void
	{
		$entries = $this->entries->photos(
			fn (string $album, string $photo): string => self::ROOT . '/' . $album . '/' . $photo,
			fn (SitemapPhotoRow $row): ?string => $row->image_path === null ? null : 'https://example.com/uploads/' . $row->image_path,
			[
				new SitemapPhotoRow('pppppppppppppppppppppppp', 'summer-2026', '2026-01-02 03:04:05.678', 'medium/a.jpg', 'images', 3),
				new SitemapPhotoRow('qqqqqqqqqqqqqqqqqqqqqqqq', 'aaaaaaaaaaaaaaaaaaaaaaaa', null),
			],
		);

		self::assertEquals([
			new SitemapEntry(self::ROOT . '/summer-2026/pppppppppppppppppppppppp', '2026-01-02T03:04:05+00:00', 'https://example.com/uploads/medium/a.jpg'),
			new SitemapEntry(self::ROOT . '/aaaaaaaaaaaaaaaaaaaaaaaa/qqqqqqqqqqqqqqqqqqqqqqqq'),
		], $entries);
	}

	private function row(string $id, ?string $slug, ?string $updated_at, ?string $max_taken_at): SitemapRow
	{
		return new SitemapRow($id, $slug, $updated_at, $max_taken_at);
	}
}
