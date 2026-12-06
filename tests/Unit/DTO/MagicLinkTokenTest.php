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

use App\DTO\MagicLinkToken;
use ParagonIE\ConstantTime\Base64UrlSafe;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\AbstractTestCase;

/**
 * Feature 130, FR-130-07, DO-130-02, NFR-130-04: the token is one base64url
 * value of 48 bytes: user id and expiry (`J`, 8 bytes each), then the raw MAC.
 */
class MagicLinkTokenTest extends AbstractTestCase
{
	private const MAC_BYTE = "\xAB";

	public function testRoundTrip(): void
	{
		$token = new MagicLinkToken(user_id: 42, expires_at: 1_765_000_000, mac: self::mac());

		$value = $token->toString();

		self::assertMatchesRegularExpression('/^[A-Za-z0-9_-]{64}$/', $value);
		self::assertEquals($token, MagicLinkToken::tryParse($value));
	}

	public function testByteLayout(): void
	{
		$token = new MagicLinkToken(user_id: 42, expires_at: 1_765_000_000, mac: self::mac());

		self::assertSame(
			pack('J', 42) . pack('J', 1_765_000_000) . self::mac(),
			Base64UrlSafe::decodeNoPadding($token->toString())
		);
	}

	public function testLargeValues(): void
	{
		$token = new MagicLinkToken(user_id: PHP_INT_MAX, expires_at: PHP_INT_MAX, mac: self::mac());

		self::assertEquals($token, MagicLinkToken::tryParse($token->toString()));
	}

	#[DataProvider('malformed')]
	public function testRejectsMalformed(string $value): void
	{
		self::assertNull(MagicLinkToken::tryParse($value));
	}

	/**
	 * @return array<string,array{0:string}>
	 */
	public static function malformed(): array
	{
		$valid = self::encode(pack('J', 42) . pack('J', 1_765_000_000) . self::mac());

		return [
			'empty' => [''],
			'one character short' => [substr($valid, 1)],
			'one character long' => [$valid . 'A'],
			'padded' => [substr($valid, 1) . '='],
			'standard base64 plus' => [substr($valid, 1) . '+'],
			'standard base64 slash' => [substr($valid, 1) . '/'],
			'whitespace' => [' ' . substr($valid, 1)],
			'dotted format' => ['42.1765000000.' . str_repeat('A', 43)],
			'zero user id' => [self::encode(pack('J', 0) . pack('J', 1_765_000_000) . self::mac())],
			'negative user id' => [self::encode(pack('J', -1) . pack('J', 1_765_000_000) . self::mac())],
			'negative expiry' => [self::encode(pack('J', 42) . pack('J', -1) . self::mac())],
		];
	}

	private static function mac(): string
	{
		return str_repeat(self::MAC_BYTE, 32);
	}

	private static function encode(string $bytes): string
	{
		return Base64UrlSafe::encodeUnpadded($bytes);
	}
}
