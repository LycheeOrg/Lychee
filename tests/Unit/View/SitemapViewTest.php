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

namespace Tests\Unit\View;

use App\DTO\SitemapEntry;
use function Safe\simplexml_load_string;
use Tests\AbstractTestCase;

/**
 * Feature 117 (FR-117-07, S-117-07, S-117-18): markup of the `sitemap` view.
 */
class SitemapViewTest extends AbstractTestCase
{
	private const XMLNS = 'http://www.sitemaps.org/schemas/sitemap/0.9';
	private const ROOT = 'https://example.com/gallery';

	public function testRootOnly(): void
	{
		$xml = $this->render([new SitemapEntry(self::ROOT)]);

		self::assertStringStartsWith('<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset', $xml);
		$doc = $this->parse($xml);
		self::assertSame(self::XMLNS, $doc->getNamespaces()['']);
		self::assertCount(1, $doc->url);
		self::assertSame(self::ROOT, (string) $doc->url[0]->loc);
		self::assertCount(0, $doc->url[0]->lastmod);
	}

	public function testEntriesInGivenOrderWithLastmodWhenSet(): void
	{
		$doc = $this->parse($this->render([
			new SitemapEntry(self::ROOT),
			new SitemapEntry(self::ROOT . '/a', '2026-01-02T03:04:05+00:00'),
			new SitemapEntry(self::ROOT . '/b'),
		]));

		self::assertCount(3, $doc->url);
		self::assertSame(self::ROOT . '/a', (string) $doc->url[1]->loc);
		self::assertSame('2026-01-02T03:04:05+00:00', (string) $doc->url[1]->lastmod);
		self::assertSame(self::ROOT . '/b', (string) $doc->url[2]->loc);
		self::assertCount(0, $doc->url[2]->lastmod);
	}

	public function testLocIsEscaped(): void
	{
		$xml = $this->render([
			new SitemapEntry(self::ROOT . '?x=1&y=2'),
			new SitemapEntry(self::ROOT . '/a?a=1&b=<"\'>'),
		]);

		self::assertStringContainsString('<loc>' . self::ROOT . '?x=1&amp;y=2</loc>', $xml);
		self::assertStringContainsString('?a=1&amp;b=&lt;&quot;&#039;&gt;</loc>', $xml);
		$doc = $this->parse($xml);
		self::assertSame(self::ROOT . '?x=1&y=2', (string) $doc->url[0]->loc);
		self::assertSame(self::ROOT . '/a?a=1&b=<"\'>', (string) $doc->url[1]->loc);
	}

	/**
	 * S-141-20: the image namespace is declared only with an image, and image URLs are escaped.
	 */
	public function testImage(): void
	{
		$without = $this->render([new SitemapEntry(self::ROOT), new SitemapEntry(self::ROOT . '/a/b')]);
		self::assertStringNotContainsString('image', $without);

		$xml = $this->render([
			new SitemapEntry(self::ROOT),
			new SitemapEntry(self::ROOT . '/a/b', '2026-01-02T03:04:05+00:00', 'https://example.com/b.jpg?x=1&y=2'),
			new SitemapEntry(self::ROOT . '/a/c'),
		]);

		self::assertStringContainsString('<image:image><image:loc>https://example.com/b.jpg?x=1&amp;y=2</image:loc></image:image>', $xml);
		$doc = $this->parse($xml);
		self::assertSame('http://www.google.com/schemas/sitemap-image/1.1', $doc->getDocNamespaces()['image']);
		self::assertCount(3, $doc->url);
		self::assertSame('https://example.com/b.jpg?x=1&y=2', (string) $doc->url[1]->children('image', true)->image->loc);
		self::assertCount(0, $doc->url[2]->children('image', true));
	}

	/**
	 * @param list<SitemapEntry> $entries
	 */
	private function render(array $entries): string
	{
		return view('sitemap', ['entries' => $entries])->render();
	}

	/**
	 * Throws when the sitemap is not well-formed XML.
	 */
	private function parse(string $xml): \SimpleXMLElement
	{
		return simplexml_load_string($xml);
	}
}
