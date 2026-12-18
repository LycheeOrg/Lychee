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

namespace Tests\Unit\Services;

use App\Models\Configs;
use App\Repositories\ConfigManager;
use App\Services\UrlValidation;
use Tests\AbstractTestCase;

class UrlValidationTest extends AbstractTestCase
{
	private UrlValidation $url_validation;

	protected function setUp(): void
	{
		parent::setUp();
		$this->url_validation = $this->makeUrlValidation();

		Configs::set('import_via_url_require_https', '1');
		Configs::set('import_via_url_forbidden_ports', '1');
		Configs::set('import_via_url_forbidden_local_ip', '1');
		Configs::set('import_via_url_forbidden_localhost', '1');
	}

	protected function tearDown(): void
	{
		Configs::set('import_via_url_require_https', '1');
		Configs::set('import_via_url_forbidden_ports', '1');
		Configs::set('import_via_url_forbidden_local_ip', '1');
		Configs::set('import_via_url_forbidden_localhost', '1');

		parent::tearDown();
	}

	/**
	 * @param \Closure|null $dns_get_record
	 */
	private function makeUrlValidation(?\Closure $dns_get_record = null): UrlValidation
	{
		return new UrlValidation(
			resolve(ConfigManager::class),
			$dns_get_record ?? fn (string $hostname, int $type = DNS_A): array => [],
		);
	}

	public function testNonStringValue(): void
	{
		$dto = $this->url_validation->validate(123);

		self::assertEquals('', $dto->url);
		self::assertNull($dto->resolved_ip);
		self::assertEquals('is not a string.', $dto->error);
	}

	public function testNullValue(): void
	{
		$dto = $this->url_validation->validate(null);

		self::assertEquals('', $dto->url);
		self::assertNull($dto->resolved_ip);
		self::assertEquals('is not a string.', $dto->error);
	}

	public function testInvalidUrlFormat(): void
	{
		$dto = $this->url_validation->validate('not-a-url');

		self::assertEquals('not-a-url', $dto->url);
		self::assertNull($dto->resolved_ip);
		self::assertEquals('is not a valid URL.', $dto->error);
	}

	public function testHttpsRequiredButNotProvided(): void
	{
		$dto = $this->url_validation->validate('http://example.com');

		self::assertEquals('must be a valid HTTPS URL.', $dto->error);
	}

	public function testUnsupportedScheme(): void
	{
		Configs::set('import_via_url_require_https', '0');

		$dto = $this->url_validation->validate('ftp://example.com');

		self::assertEquals('must be a valid HTTP or HTTPS URL.', $dto->error);
	}

	public function testForbiddenPort(): void
	{
		$dto = $this->url_validation->validate('https://example.com:8080');

		self::assertEquals('must use a valid port such as 80 or 443.', $dto->error);
	}

	public function testAllowedPort(): void
	{
		$this->url_validation = $this->makeUrlValidation(fn (string $hostname, int $type = DNS_A) => match ($type) {
			DNS_A => [['ip' => '93.184.216.34']],
			default => [],
		});

		$dto = $this->url_validation->validate('https://example.com:80');

		self::assertNull($dto->error);
		self::assertEquals('93.184.216.34', $dto->resolved_ip);
	}

	public function testForbiddenPrivateIp(): void
	{
		$dto = $this->url_validation->validate('https://192.168.1.1');

		self::assertEquals('must not resolve to a private or reserved IP address.', $dto->error);
	}

	public function testForbiddenLocalIp(): void
	{
		$to_be_blocked = [
			// normal ips
			'https://127.0.0.1',
			'https://192.168.1.1',
			// Long ips
			'https://2130706433',
			'https://3232235521',
			'https://2852039166',
			// Hex upper
			'https://0X7F000001',
			'https://0X7F.0.0.1',
			// Hex lower
			'https://0x7f000001',
			'https://0x7f.0.0.1',
			// Octal
			'https://0177.0.0.1',
			'https://0254.16.0.1',
			// Shortened or compressed forms of IPs
			'https://127.1',
			'https://0',
			// Ipv6 format
			'https://[::ffff:127.0.0.1]',
		];

		foreach ($to_be_blocked as $url) {
			$dto = $this->url_validation->validate($url);
			self::assertEquals('must not resolve to a private or reserved IP address.', $dto->error, $url . ' should be blocked');
		}
	}

	public function testIpNumberAbove32BitsIsRejected(): void
	{
		// Rejected whatever the import settings, so 32-bit and 64-bit PHP agree and DNS is never asked.
		Configs::set('import_via_url_require_https', '0');
		Configs::set('import_via_url_forbidden_ports', '0');
		Configs::set('import_via_url_forbidden_local_ip', '0');
		Configs::set('import_via_url_forbidden_localhost', '0');

		$dns_queries = [];
		$this->url_validation = $this->makeUrlValidation(function (string $hostname) use (&$dns_queries): array {
			$dns_queries[] = $hostname;

			return [];
		});

		$to_be_blocked = [
			'https://4294967296' => 'Invalid IP number: 4294967296',
			// 2^32 + 8.8.8.8: long2ip() used to wrap this around to 8.8.8.8.
			'https://4429711368' => 'Invalid IP number: 4429711368',
			// Used to throw a TypeError in long2ip().
			'https://99999999999999999999' => 'Invalid IP number: 99999999999999999999',
			'https://0x100000000' => 'Invalid IP number: 4294967296',
			'https://040000000000' => 'Invalid IP number: 4294967296',
		];

		foreach ($to_be_blocked as $url => $error) {
			$dto = $this->url_validation->validate($url);
			self::assertEquals($error, $dto->error, $url . ' should be blocked');
			self::assertNull($dto->resolved_ip, $url . ' should not be resolved');
		}

		self::assertSame([], $dns_queries);
	}

	public function testHighestIpNumberIsStillAnAddress(): void
	{
		$dto = $this->url_validation->validate('https://4294967295');

		self::assertEquals('must not resolve to a private or reserved IP address.', $dto->error);
	}

	public function testNumericLookingHostnameIsResolvedThroughDns(): void
	{
		// No HTTP client reads "1e270000001" as an IPv4 address: it is a host name and must
		// go through DNS like any other name, so the fetch can be pinned to the checked address.
		$dns_queries = [];
		$this->url_validation = $this->makeUrlValidation(function (string $hostname, int $type) use (&$dns_queries): array {
			$dns_queries[] = $hostname;

			return $type === DNS_A ? [['ip' => '93.184.216.34']] : [];
		});

		$dto = $this->url_validation->validate('https://1e270000001/test.jpg');

		self::assertNull($dto->error);
		self::assertEquals('93.184.216.34', $dto->resolved_ip);
		self::assertSame(['1e270000001', '1e270000001'], $dns_queries);

		// Used to be read as the number 100000, i.e. 0.1.134.160.
		$dns_queries = [];
		$dto = $this->url_validation->validate('https://1e5/test.jpg');

		self::assertNull($dto->error);
		self::assertEquals('93.184.216.34', $dto->resolved_ip);
		self::assertSame(['1e5', '1e5'], $dns_queries);
	}

	public function testNumericLookingHostnameResolvingToPrivateIpIsRejected(): void
	{
		$this->url_validation = $this->makeUrlValidation(fn (string $hostname, int $type) => match ($type) {
			DNS_A => [['ip' => '10.0.0.1']],
			default => [],
		});

		$dto = $this->url_validation->validate('https://1e270000001/test.jpg');

		self::assertEquals('must not resolve to a private or reserved IP address.', $dto->error);
	}

	public function testNumericLookingHostnameWithoutDnsRecordIsNotResolved(): void
	{
		$dto = $this->url_validation->validate('https://1e270000001/test.jpg');

		self::assertNull($dto->error);
		self::assertNull($dto->resolved_ip);
	}

	public function testForbiddenLocalhost(): void
	{
		Configs::set('import_via_url_forbidden_local_ip', '0');

		$dto = $this->url_validation->validate('https://localhost');

		self::assertEquals('must not resolve to localhost.', $dto->error);
	}

	public function testForbiddenPrivateIpViaHostname(): void
	{
		$this->url_validation = $this->makeUrlValidation(fn (string $hostname, int $type = DNS_A) => match ($type) {
			DNS_A => [['ip' => '192.168.0.1']],
			default => [],
		});

		$dto = $this->url_validation->validate('https://evil.example.com/test.jpg');

		self::assertEquals('must not resolve to a private or reserved IP address.', $dto->error);
	}

	public function testForbiddenLocalhostViaHostnameIpv4(): void
	{
		$this->url_validation = $this->makeUrlValidation(fn (string $hostname, int $type = DNS_A) => match ($type) {
			DNS_A => [['ip' => '127.0.0.1']],
			default => [],
		});
		Configs::set('import_via_url_forbidden_local_ip', '0');

		$dto = $this->url_validation->validate('https://evil.example.com/test.jpg');

		self::assertEquals('must not resolve to localhost.', $dto->error);
	}

	public function testForbiddenLocalhostViaHostnameIpv6(): void
	{
		$this->url_validation = $this->makeUrlValidation(fn (string $hostname, int $type = DNS_AAAA) => match ($type) {
			DNS_AAAA => [['ipv6' => '::1']],
			default => [],
		});
		Configs::set('import_via_url_forbidden_local_ip', '0');

		$dto = $this->url_validation->validate('https://evil.example.com/test.jpg');

		self::assertEquals('must not resolve to localhost.', $dto->error);
	}

	public function testValidUrlWithNoRestrictionsCorrectScheme(): void
	{
		Configs::set('import_via_url_require_https', '0');
		Configs::set('import_via_url_forbidden_ports', '0');
		Configs::set('import_via_url_forbidden_local_ip', '0');
		Configs::set('import_via_url_forbidden_localhost', '0');

		$dto = $this->url_validation->validate('http://192.168.0.1:5432');

		self::assertNull($dto->error);
		self::assertEquals('192.168.0.1', $dto->resolved_ip);
	}

	public function testValidUrlWithNoRestrictionsAndUnresolvedHost(): void
	{
		Configs::set('import_via_url_require_https', '0');
		Configs::set('import_via_url_forbidden_ports', '0');
		Configs::set('import_via_url_forbidden_local_ip', '0');
		Configs::set('import_via_url_forbidden_localhost', '0');

		$dto = $this->url_validation->validate('http://example.com:5432');

		self::assertNull($dto->error);
		self::assertNull($dto->resolved_ip);
	}

	public function testForbiddenNat64ExpandedSpellingLiteral(): void
	{
		// 64:ff9b:0:0:0:0:7f00:1 is the NAT64 mapping of 127.0.0.1 written in expanded form.
		$dto = $this->url_validation->validate('https://[64:ff9b:0:0:0:0:7f00:1]/test.jpg');

		self::assertEquals('must not resolve to a private or reserved IP address.', $dto->error);
	}

	public function testForbiddenNat64UppercaseLiteral(): void
	{
		$dto = $this->url_validation->validate('https://[64:FF9B::7F00:1]/test.jpg');

		self::assertEquals('must not resolve to a private or reserved IP address.', $dto->error);
	}

	public function testForbiddenNat64MetadataViaHostname(): void
	{
		// 64:ff9b::a9fe:a9fe is the NAT64 mapping of 169.254.169.254 (cloud metadata).
		$this->url_validation = $this->makeUrlValidation(fn (string $hostname, int $type = DNS_AAAA) => match ($type) {
			DNS_AAAA => [['ipv6' => '64:ff9b::a9fe:a9fe']],
			default => [],
		});

		$dto = $this->url_validation->validate('https://evil.example.com/test.jpg');

		self::assertEquals('must not resolve to a private or reserved IP address.', $dto->error);
	}

	public function testForbiddenNat64LocalUsePrefixLiteral(): void
	{
		// RFC 8215 local-use NAT64 (64:ff9b:1::/48).
		$dto = $this->url_validation->validate('https://[64:ff9b:1::7f00:1]/test.jpg');

		self::assertEquals('must not resolve to a private or reserved IP address.', $dto->error);
	}

	public function testForbidden6to4PrivateLiteral(): void
	{
		// 6to4 (2002::/16) embedding 127.0.0.1.
		$dto = $this->url_validation->validate('https://[2002:7f00:1::]/test.jpg');

		self::assertEquals('must not resolve to a private or reserved IP address.', $dto->error);
	}

	public function testForbiddenIpv4MappedLoopbackLiteral(): void
	{
		$dto = $this->url_validation->validate('https://[::ffff:127.0.0.1]/test.jpg');

		self::assertEquals('must not resolve to a private or reserved IP address.', $dto->error);
	}

	public function testAllowedNat64PublicLiteral(): void
	{
		// 64:ff9b::808:808 is the NAT64 mapping of 8.8.8.8 (public) and must not be blocked.
		$dto = $this->url_validation->validate('https://[64:ff9b::808:808]/test.jpg');

		self::assertNull($dto->error);
	}

	public function testForbiddenTeredoLiterals(): void
	{
		// Teredo (2001::/32) carries the server IPv4 in bits 32..63 and the client IPv4,
		// every bit inverted, in the last 32 bits.
		$to_be_blocked = [
			// Client 169.254.169.254, in several spellings.
			'https://[2001:0:4136:e378:0:0:5601:5601]/x.jpg',
			'https://[2001:0000:4136:E378:0000:0000:5601:5601]/x.jpg',
			'https://[2001:0:4136:e378::5601:5601]/x.jpg',
			// Client 127.255.0.1.
			'https://[2001:0:4136:e378:0:0:8000:fffe]/x.jpg',
			// Client 127.0.0.1.
			'https://[2001:0:4136:e378::80ff:fffe]/x.jpg',
			// Server 0.0.0.0, client 169.254.169.254.
			'https://[2001::5601:5601]/x.jpg',
			// Server 10.0.0.1, client 93.184.216.34 (public).
			'https://[2001:0:a00:1::a247:27dd]/x.jpg',
		];

		foreach ($to_be_blocked as $url) {
			$dto = $this->url_validation->validate($url);
			self::assertEquals('must not resolve to a private or reserved IP address.', $dto->error, $url . ' should be blocked');
		}
	}

	public function testForbiddenIsatapLiterals(): void
	{
		// ISATAP: interface identifier 0:5efe (200:5efe with the u bit) followed by the IPv4, under any prefix.
		$to_be_blocked = [
			// 169.254.169.254, hexadecimal and dotted.
			'https://[2001:4860:4860::5efe:a9fe:a9fe]/x.jpg',
			'https://[2001:4860:4860::5efe:169.254.169.254]/x.jpg',
			// 10.0.0.5.
			'https://[2001:4860:4860::5efe:0a00:0005]/x.jpg',
			// 10.0.0.5, u bit set.
			'https://[2001:4860:4860:0:200:5efe:a00:5]/x.jpg',
			// 127.0.0.1 without a prefix.
			'https://[::5efe:7f00:1]/x.jpg',
			// 6to4 prefix of 93.184.216.34 (public), ISATAP 10.0.0.5.
			'https://[2002:5db8:d822:1:0:5efe:a00:5]/x.jpg',
			// Teredo server and client public, ISATAP 169.254.169.254.
			'https://[2001:0:4136:e378:0:5efe:a9fe:a9fe]/x.jpg',
		];

		foreach ($to_be_blocked as $url) {
			$dto = $this->url_validation->validate($url);
			self::assertEquals('must not resolve to a private or reserved IP address.', $dto->error, $url . ' should be blocked');
		}
	}

	public function testForbiddenTeredoAndIsatapViaHostname(): void
	{
		$records = [
			'2001:0:4136:e378:0:0:5601:5601',
			'2001:0:4136:e378:0:0:8000:fffe',
			'2001:4860:4860::5efe:a9fe:a9fe',
		];

		foreach ($records as $ipv6) {
			$this->url_validation = $this->makeUrlValidation(fn (string $hostname, int $type) => match ($type) {
				DNS_AAAA => [['ipv6' => $ipv6]],
				default => [],
			});

			$dto = $this->url_validation->validate('https://evil.example.com/test.jpg');

			self::assertEquals('must not resolve to a private or reserved IP address.', $dto->error, $ipv6 . ' should be blocked');
		}
	}

	public function testForbiddenNotGloballyReachableIpv4Literals(): void
	{
		// IPv4 ranges of the IANA special-purpose registry that are not globally
		// reachable but that PHP's filter_var() admits, and multicast.
		$to_be_blocked = [
			// Shared address space 100.64.0.0/10, first and last address.
			'https://100.64.0.0/x.jpg',
			'https://100.127.255.255/x.jpg',
			// 100.100.100.200 (cloud metadata), in several spellings.
			'https://100.100.100.200/x.jpg',
			'https://1684301000/x.jpg',
			'https://0x646464c8/x.jpg',
			'https://014431062310/x.jpg',
			// IETF protocol assignments 192.0.0.0/24.
			'https://192.0.0.1/x.jpg',
			'https://192.0.0.170/x.jpg',
			// Documentation 192.0.2.0/24, 198.51.100.0/24, 203.0.113.0/24.
			'https://192.0.2.45/x.jpg',
			'https://198.51.100.1/x.jpg',
			'https://203.0.113.255/x.jpg',
			// Benchmarking 198.18.0.0/15.
			'https://198.18.0.0/x.jpg',
			'https://198.19.255.255/x.jpg',
			// Multicast 224.0.0.0/4.
			'https://224.0.0.1/x.jpg',
			'https://239.255.255.255/x.jpg',
		];

		foreach ($to_be_blocked as $url) {
			$dto = $this->url_validation->validate($url);
			self::assertEquals('must not resolve to a private or reserved IP address.', $dto->error, $url . ' should be blocked');
		}
	}

	public function testForbiddenNotGloballyReachableIpv4EmbeddedInIpv6(): void
	{
		// 100.100.100.200 carried by each IPv6 transition mechanism.
		$to_be_blocked = [
			'https://[::ffff:100.100.100.200]/x.jpg',
			'https://[64:ff9b::6464:64c8]/x.jpg',
			'https://[2002:6464:64c8::1]/x.jpg',
			'https://[2001:0:4136:e378::9b9b:9b37]/x.jpg',
			'https://[2001:4860:4860::5efe:6464:64c8]/x.jpg',
		];

		foreach ($to_be_blocked as $url) {
			$dto = $this->url_validation->validate($url);
			self::assertEquals('must not resolve to a private or reserved IP address.', $dto->error, $url . ' should be blocked');
		}
	}

	public function testForbiddenNotGloballyReachableIpv4ViaHostname(): void
	{
		$this->url_validation = $this->makeUrlValidation(fn (string $hostname, int $type) => match ($type) {
			DNS_A => [['ip' => '100.100.100.200']],
			default => [],
		});

		$dto = $this->url_validation->validate('https://evil.example.com/test.jpg');

		self::assertEquals('must not resolve to a private or reserved IP address.', $dto->error);
	}

	public function testAllowedIpv4NextToNotGloballyReachableRanges(): void
	{
		$to_be_allowed = [
			'100.63.255.255',
			'100.128.0.0',
			'192.0.1.255',
			'192.0.3.0',
			'198.17.255.255',
			'198.20.0.0',
			'198.51.99.255',
			'203.0.114.0',
			'223.255.255.255',
			// Special-purpose but globally reachable: AS112 and AMT.
			'192.31.196.1',
			'192.52.193.1',
			'192.175.48.1',
		];

		foreach ($to_be_allowed as $ip) {
			$dto = $this->url_validation->validate('https://' . $ip . '/x.jpg');
			self::assertNull($dto->error, $ip . ' should be allowed');
			self::assertSame($ip, $dto->resolved_ip);
		}
	}

	public function testAllowedTeredoIsatapAndPublicIpv6Literals(): void
	{
		$to_be_allowed = [
			// Teredo, server 65.54.227.120, client 93.184.216.34.
			'https://[2001:0:4136:e378:8000:63bf:a247:27dd]/x.jpg' => '2001:0:4136:e378:8000:63bf:a247:27dd',
			// ISATAP embedding 93.184.216.34.
			'https://[2001:4860:4860::5efe:5db8:d822]/x.jpg' => '2001:4860:4860::5efe:5db8:d822',
			'https://[2001:4860:4860::8888]/x.jpg' => '2001:4860:4860::8888',
			'https://[2606:4700:4700::1111]/x.jpg' => '2606:4700:4700::1111',
		];

		foreach ($to_be_allowed as $url => $ip) {
			$dto = $this->url_validation->validate($url);
			self::assertNull($dto->error, $url . ' should be allowed');
			self::assertSame($ip, $dto->resolved_ip);
		}
	}
}
