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

namespace Tests\Unit\DTO;

use App\DTO\PinnedUrlDTO;
use App\DTO\UrlValidatedDTO;
use App\Exceptions\Internal\LycheeLogicException;
use Tests\AbstractTestCase;

class PinnedUrlDTOTest extends AbstractTestCase
{
	public function testHostIsReplacedByResolvedIp(): void
	{
		$pinned = PinnedUrlDTO::fromValidatedUrl(new UrlValidatedDTO(
			url: 'https://example.com/photos/test.jpg?size=large#top',
			resolved_ip: '93.184.216.34',
			error: null,
		));

		self::assertSame('https://93.184.216.34/photos/test.jpg?size=large', $pinned->url);
		self::assertSame('example.com', $pinned->host_header);
		self::assertSame('example.com', $pinned->peer_name);
	}

	public function testExplicitPortIsKept(): void
	{
		$pinned = PinnedUrlDTO::fromValidatedUrl(new UrlValidatedDTO(
			url: 'http://Example.com:8080/test.jpg',
			resolved_ip: '93.184.216.34',
			error: null,
		));

		self::assertSame('http://93.184.216.34:8080/test.jpg', $pinned->url);
		self::assertSame('Example.com:8080', $pinned->host_header);
		self::assertSame('Example.com', $pinned->peer_name);
	}

	public function testUserInfoIsKept(): void
	{
		$pinned = PinnedUrlDTO::fromValidatedUrl(new UrlValidatedDTO(
			url: 'https://user:secret@example.com/test.jpg',
			resolved_ip: '93.184.216.34',
			error: null,
		));

		self::assertSame('https://user:secret@93.184.216.34/test.jpg', $pinned->url);
		self::assertSame('example.com', $pinned->host_header);
	}

	public function testIpv6AddressIsBracketed(): void
	{
		$pinned = PinnedUrlDTO::fromValidatedUrl(new UrlValidatedDTO(
			url: 'https://example.com/test.jpg',
			resolved_ip: '2606:2800:220:1::1',
			error: null,
		));

		self::assertSame('https://[2606:2800:220:1::1]/test.jpg', $pinned->url);
		self::assertSame('example.com', $pinned->host_header);
	}

	public function testIpv6LiteralHostKeepsBracketsInHostHeaderOnly(): void
	{
		$pinned = PinnedUrlDTO::fromValidatedUrl(new UrlValidatedDTO(
			url: 'https://[2606:2800:220:1::1]:443',
			resolved_ip: '2606:2800:220:1::1',
			error: null,
		));

		self::assertSame('https://[2606:2800:220:1::1]:443', $pinned->url);
		self::assertSame('[2606:2800:220:1::1]:443', $pinned->host_header);
		self::assertSame('2606:2800:220:1::1', $pinned->peer_name);
	}

	public function testUnresolvedUrlIsRefused(): void
	{
		$this->expectException(LycheeLogicException::class);

		PinnedUrlDTO::fromValidatedUrl(new UrlValidatedDTO(
			url: 'https://example.com/test.jpg',
			resolved_ip: null,
			error: null,
		));
	}
}
