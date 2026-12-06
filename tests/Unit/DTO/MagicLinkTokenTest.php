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
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\AbstractTestCase;

/**
 * Feature 130, FR-130-07, NFR-130-04: the `{user_id}.{expires_at}.{mac}` token.
 */
class MagicLinkTokenTest extends AbstractTestCase
{
	private const MAC = 'AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA';

	public function testRoundTrip(): void
	{
		$token = new MagicLinkToken(user_id: 42, expires_at: 1_765_000_000, mac: self::MAC);

		self::assertSame('42.1765000000.' . self::MAC, $token->toString());
		self::assertEquals($token, MagicLinkToken::tryParse($token->toString()));
	}

	public function testParsesBase64UrlAlphabet(): void
	{
		$mac = 'abcXYZ0129-_abcXYZ0129-_abcXYZ0129-_abcXYZ0';

		$token = MagicLinkToken::tryParse('7.123.' . $mac);

		self::assertNotNull($token);
		self::assertSame(7, $token->user_id);
		self::assertSame(123, $token->expires_at);
		self::assertSame($mac, $token->mac);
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
		return [
			'empty' => [''],
			'two parts' => ['42.' . self::MAC],
			'four parts' => ['42.1765000000.' . self::MAC . '.x'],
			'user id not a number' => ['abc.1765000000.' . self::MAC],
			'negative user id' => ['-1.1765000000.' . self::MAC],
			'zero user id' => ['0.1765000000.' . self::MAC],
			'user id with leading zero' => ['042.1765000000.' . self::MAC],
			'user id too long' => ['12345678901.1765000000.' . self::MAC],
			'expiry not a number' => ['42.soon.' . self::MAC],
			'expiry too long' => ['42.1234567890123.' . self::MAC],
			'mac too short' => ['42.1765000000.' . substr(self::MAC, 1)],
			'mac too long' => ['42.1765000000.' . self::MAC . 'A'],
			'mac with padding' => ['42.1765000000.' . substr(self::MAC, 1) . '='],
			'mac with base64 plus' => ['42.1765000000.' . substr(self::MAC, 1) . '+'],
			'whitespace' => [' 42.1765000000.' . self::MAC],
		];
	}
}
