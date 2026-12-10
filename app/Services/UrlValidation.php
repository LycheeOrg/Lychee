<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Services;

use App\DTO\UrlValidatedDTO;
use App\Exceptions\Internal\LycheeInvalidArgumentException;
use App\Repositories\ConfigManager;
use Safe\Exceptions\NetworkException;
use Safe\Exceptions\UrlException;
use function Safe\inet_ntop;
use function Safe\inet_pton;
use function Safe\long2ip;
use function Safe\parse_url;
use function Safe\preg_match;
use Symfony\Component\HttpFoundation\IpUtils;

class UrlValidation
{
	/**
	 * IPv4 ranges that are never a public host but that filter_var() admits with
	 * FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE: the ranges of the IANA
	 * special-purpose registry that are not globally reachable, and multicast.
	 */
	private const NOT_GLOBAL_IPV4_RANGES = [
		'100.64.0.0/10',   // Shared address space (RFC 6598): carrier-grade NAT, some cloud metadata services
		'192.0.0.0/24',    // IETF protocol assignments (RFC 6890)
		'192.0.2.0/24',    // Documentation TEST-NET-1 (RFC 5737)
		'198.18.0.0/15',   // Benchmarking (RFC 2544)
		'198.51.100.0/24', // Documentation TEST-NET-2 (RFC 5737)
		'203.0.113.0/24',  // Documentation TEST-NET-3 (RFC 5737)
		'224.0.0.0/4',     // Multicast (RFC 5771)
	];

	/**
	 * @param \Closure $dns_get_record defaulted to dns_get_record(string $hostname, int $type = ?, array &$authoritative_name_servers = ?, array &$additional_records = ?, bool $raw = ?): array|false
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ConfigManager $config_manager,
		private \Closure|null $dns_get_record = null,
	) {
		$this->dns_get_record = $dns_get_record ?? \Closure::fromCallable('dns_get_record');
	}

	public function validate(mixed $value): UrlValidatedDTO
	{
		if (!is_string($value)) {
			return UrlValidatedDTO::fromError(
				url: '',
				error: 'is not a string.',
			);
		}

		// Validate we are dealing with a valid URL.
		// Note: This does not check whether the URL is reachable, only that it is syntactically correct.
		if (!filter_var($value, FILTER_VALIDATE_URL)) {
			return UrlValidatedDTO::fromError(
				url: $value,
				error: 'is not a valid URL.',
			);
		}

		try {
			// Get the URL components.
			/** @var array{scheme?:string,host?:string,port?:int<0,65535>} $url */
			$url = parse_url($value);
			// @codeCoverageIgnoreStart
			// This is already filtered by the previous filter_var check, but we catch it here
			// to ensure we handle any unexpected exceptions gracefully.
		} catch (UrlException) {
			return UrlValidatedDTO::fromError(
				url: $value,
				error: 'is not a valid URL.',
			);
		}
		// @codeCoverageIgnoreEnd

		$scheme = $url['scheme'] ?? '';
		$host = $url['host'] ?? '';
		$port = $url['port'] ?? null;

		if (
			$this->config_manager->getValueAsBool('import_via_url_require_https') &&
			$scheme !== 'https'
		) {
			return UrlValidatedDTO::fromError(
				url: $value,
				error: 'must be a valid HTTPS URL.',
			);
		}

		if (!in_array($scheme, ['https', 'http', ''], true)) {
			return UrlValidatedDTO::fromError(
				url: $value,
				error: 'must be a valid HTTP or HTTPS URL.',
			);
		}

		if (
			$this->config_manager->getValueAsBool('import_via_url_forbidden_ports') &&
			$port !== null &&
			!in_array($port, [80, 443], true)
		) {
			return UrlValidatedDTO::fromError(
				url: $value,
				error: 'must use a valid port such as 80 or 443.',
			);
		}

		try {
			$resolved_ips = $this->resolveHostToIPs($host);
		} catch (LycheeInvalidArgumentException $e) {
			return UrlValidatedDTO::fromError(
				url: $value,
				error: $e->getMessage(),
			);
		}

		if (
			$this->config_manager->getValueAsBool('import_via_url_forbidden_local_ip') &&
			$this->hasPrivateOrReservedIP($resolved_ips)
		) {
			return UrlValidatedDTO::fromError(
				url: $value,
				error: 'must not resolve to a private or reserved IP address.',
			);
		}

		if (
			$this->config_manager->getValueAsBool('import_via_url_forbidden_localhost') &&
			$this->hasLocalhostIP($host, $resolved_ips)
		) {
			return UrlValidatedDTO::fromError(
				url: $value,
				error: 'must not resolve to localhost.',
			);
		}

		return new UrlValidatedDTO(
			url: $value,
			resolved_ip: $resolved_ips[0] ?? null,
			error: null,
		);
	}

	/**
	 * Resolve a hostname to its IP addresses.
	 *
	 * If the host is already an IP address, return it directly.
	 *
	 * @return string[]
	 */
	private function resolveHostToIPs(string $host): array
	{
		// IPv6 literals are returned by parse_url() wrapped in brackets, e.g. "[::1]".
		if (str_starts_with($host, '[') && str_ends_with($host, ']')) {
			$host = substr($host, 1, -1);
		}

		// If the host is already a valid IP, no resolution needed.
		if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
			return [$host];
		}

		// Remove last dot if exists
		$host = rtrim($host, '.');

		$hex = $this->octalHexToIp($host);
		if ($hex !== null) {
			return [$hex];
		}

		$ip = $this->stringToIp($host);
		if ($ip !== null) {
			return [$ip];
		}

		$ips = [];

		try {
			// Resolve A records (IPv4).
			$a_records = call_user_func($this->dns_get_record, $host, DNS_A);
			if ($a_records !== false) {
				foreach ($a_records as $record) {
					$ips[] = $record['ip'];
				}
			}

			// Resolve AAAA records (IPv6).
			$aaaa_records = call_user_func($this->dns_get_record, $host, DNS_AAAA);
			if ($aaaa_records !== false) {
				foreach ($aaaa_records as $record) {
					$ips[] = $record['ipv6'];
				}
			}
		} catch (\ErrorException) {
			// DNS resolution failed — return empty array.
			// The hostname checks (e.g. literal "localhost") still apply.
		}

		return $ips;
	}

	private function octalHexToIp(string $ip_number): ?string
	{
		if (!str_contains($ip_number, '.')) {
			return null;
		}

		// Validate that this is Maybe an ip: it contains only digits, x, and dots.
		// Goal is to weed out things like 0day.de
		if (preg_match('/^(0[xX][0-9a-fA-F]+|[0-9]+)(\.(0[xX][0-9a-fA-F]+|[0-9]+)){0,3}$/', $ip_number) !== 1) {
			return null;
		}

		$ip_number = explode('.', $ip_number);
		$ip = [];
		foreach ($ip_number as $ip_part) {
			if ($this->validateHex($ip_part)) {
				$ip_part = hexdec($ip_part);
			}
			if ($this->validateOctal($ip_part)) {
				$ip_part = octdec($ip_part);
			}
			$ip[] = $ip_part;
		}

		return implode('.', $ip);
	}

	/**
	 * Validate that this is a correct hex number.
	 *
	 * @throws LycheeInvalidArgumentException
	 */
	private function validateHex(string $ip_part): bool
	{
		if (!str_starts_with($ip_part, '0x') && !str_starts_with($ip_part, '0X')) {
			return false;
		}
		if (ctype_xdigit(substr($ip_part, 2))) {
			return true;
		}
		throw new LycheeInvalidArgumentException("Invalid hexadecimal IP part: $ip_part");
	}

	/**
	 * Validate that this is a correct octal number.
	 *
	 * @throws LycheeInvalidArgumentException
	 */
	private function validateOctal(string $ip_part): bool
	{
		if ($ip_part === '0') {
			return true;
		}
		if (!str_starts_with($ip_part, '0')) {
			return false;
		}
		if (ctype_digit(substr($ip_part, 1)) && !(str_contains($ip_part, '8') || str_contains($ip_part, '9'))) {
			return true;
		}
		throw new LycheeInvalidArgumentException("Invalid octal IP part: $ip_part");
	}

	/**
	 * Convert a string full of numbers into it's IP equivalent.
	 *
	 * @return string|null null when the host is not a single IP number
	 *
	 * @throws LycheeInvalidArgumentException when the number is not a valid IPv4 address
	 */
	private function stringToIp(string $ip_number): ?string
	{
		// Skip if the IP number contains dots, as it's not a single numeric IP.
		if (str_contains($ip_number, '.')) {
			return null;
		}

		// Handle hexadecimal IP numbers, e.g. "0x7f000001" for 127.0.0.1.
		if ($this->validateHex($ip_number)) {
			$ip_number = hexdec($ip_number);
		}

		// Handle octal IP numbers e.g. 0177.0.0.1
		if ($this->validateOctal($ip_number)) {
			$ip_number = octdec($ip_number);
		}

		// Only plain decimal digits are an IP number. is_numeric() would also accept exponent
		// notation such as "1e270000001", which HTTP clients treat as a host name: it must go to DNS.
		if (is_string($ip_number) && !ctype_digit($ip_number)) {
			return null;
		}

		// An IPv4 address holds 32 bits. A larger number would wrap around in long2ip() on 64-bit PHP
		// and fail the conversion on 32-bit PHP, so the two would disagree: reject it on both.
		if ((float) $ip_number > 4294967295) {
			throw new LycheeInvalidArgumentException("Invalid IP number: $ip_number");
		}

		// 32 bit integer architecture work around.
		if (PHP_INT_SIZE === 4) {
			// `decbin()` takes a native int, which cannot hold addresses above 127.255.255.255 here.
			$bin_str = sprintf('%032s', base_convert((string) $ip_number, 10, 2));
			if (strlen($bin_str) !== 32) {
				// Not a valid 32-bit binary string.
				return null;
			}

			$ip_arr = [];
			for ($i = 0; $i < 4; $i++) {
				$ip_arr[] = bindec(substr($bin_str, $i * 8, 8));
			}

			return implode('.', $ip_arr);
		}

		try {
			return long2ip($ip_number);
		} catch (\ErrorException) {
			return null;
		}
	}

	/**
	 * Check if any of the resolved IPs are private or reserved.
	 *
	 * @param string[] $ips
	 */
	private function hasPrivateOrReservedIP(array $ips): bool
	{
		foreach ($ips as $ip) {
			if ($this->isPrivateOrReservedAddress($ip)) {
				return true;
			}

			// filter_var() does not decode IPv6 transition addresses that embed an
			// internal IPv4 (NAT64 64:ff9b::/96, RFC 8215 local-use 64:ff9b:1::/48,
			// 6to4 2002::/16, Teredo 2001::/32, ISATAP, IPv4-mapped ::ffff:0:0/96,
			// IPv4-compatible ::/96). On a host with such routing these resolve to the
			// embedded target, so the check must decode them. We judge the binary form,
			// so alternative textual spellings (compressed, expanded, upper-case, leading
			// zeros, dotted quad) cannot bypass it.
			if ($this->embedsPrivateOrReservedIPv4($ip)) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether an IPv4 or IPv6 address is private or reserved: the ranges of
	 * filter_var(), and for IPv4 also NOT_GLOBAL_IPV4_RANGES.
	 *
	 * @param string $ip
	 *
	 * @return bool
	 */
	private function isPrivateOrReservedAddress(string $ip): bool
	{
		if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
			return true;
		}

		return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false &&
			IpUtils::checkIp($ip, self::NOT_GLOBAL_IPV4_RANGES);
	}

	/**
	 * Whether an IPv6 address embeds a private, reserved or loopback IPv4 via an
	 * address-transition mechanism.
	 *
	 * The test operates on the 16-byte binary form produced by inet_pton(), which
	 * is independent of how the address was written, so equivalent spellings of the
	 * same address (e.g. "64:ff9b::7f00:1", "64:ff9b:0:0:0:0:7f00:1", "64:FF9B::7F00:1")
	 * are all caught.
	 */
	private function embedsPrivateOrReservedIPv4(string $ip): bool
	{
		try {
			$bin = inet_pton($ip);
		} catch (NetworkException) {
			return false;
		}

		// Only a 16-byte IPv6 address can wrap an IPv4 address.
		if (strlen($bin) !== 16) {
			return false;
		}

		// RFC 8215 local-use NAT64 (64:ff9b:1::/48): the embedded IPv4 position is not
		// fixed for this range, so reject the whole prefix.
		if (str_starts_with($bin, "\x00\x64\xff\x9b\x00\x01")) {
			return true;
		}

		foreach ($this->embeddedIPv4s($bin) as $embedded) {
			if ($this->isPrivateOrReservedIPv4($embedded)) {
				return true;
			}
		}

		return false;
	}

	/**
	 * The IPv4 addresses a 16-byte IPv6 address hands traffic to through an
	 * address-transition mechanism, as 4-byte strings.
	 *
	 * Every mechanism is tested on its own: one address can match several
	 * (e.g. an ISATAP interface identifier under a 6to4 or Teredo prefix), and
	 * each IPv4 it carries is a destination.
	 *
	 * @param string $bin
	 *
	 * @return string[]
	 */
	private function embeddedIPv4s(string $bin): array
	{
		$embedded = [];

		$high_12 = substr($bin, 0, 12);
		$mapped_prefix = "\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\xff\xff"; // ::ffff:0:0/96 (IPv4-mapped)
		$compat_prefix = "\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00"; // ::/96 (IPv4-compatible, deprecated)
		$nat64_prefix = "\x00\x64\xff\x9b\x00\x00\x00\x00\x00\x00\x00\x00";  // 64:ff9b::/96 (well-known NAT64)
		if (in_array($high_12, [$mapped_prefix, $compat_prefix, $nat64_prefix], true)) {
			$embedded[] = substr($bin, 12, 4); // IPv4 carried in the low 32 bits
		}

		// 6to4 (2002::/16) carries the IPv4 in bytes 2..5.
		if (str_starts_with($bin, "\x20\x02")) {
			$embedded[] = substr($bin, 2, 4);
		}

		// Teredo (RFC 4380, 2001::/32) carries the server IPv4 in bytes 4..7 and the
		// client IPv4, every bit inverted, in bytes 12..15. A Teredo host sends to both.
		if (str_starts_with($bin, "\x20\x01\x00\x00")) {
			$embedded[] = substr($bin, 4, 4);
			$embedded[] = ~substr($bin, 12, 4);
		}

		// ISATAP (RFC 5214), under any prefix: interface identifier 00-00-5E-FE, or
		// 02-00-5E-FE for a global IPv4, followed by the IPv4. The u and g bits of the
		// first byte are ignored so that no variant of the identifier slips through.
		if ((ord($bin[8]) & 0xFC) === 0 && substr($bin, 9, 3) === "\x00\x5e\xfe") {
			$embedded[] = substr($bin, 12, 4);
		}

		return $embedded;
	}

	/**
	 * Whether a 4-byte IPv4 address is private or reserved.
	 *
	 * @param string $bin
	 *
	 * @return bool
	 */
	private function isPrivateOrReservedIPv4(string $bin): bool
	{
		try {
			$ip = inet_ntop($bin);
		} catch (NetworkException) {
			return true; // undecodable embedded address — fail closed
		}

		return $this->isPrivateOrReservedAddress($ip);
	}

	/**
	 * Check if the host or any resolved IP is localhost.
	 *
	 * @param string[] $ips
	 */
	private function hasLocalhostIP(string $host, array $ips): bool
	{
		if (strtolower($host) === 'localhost') {
			return true;
		}

		$loopback_v6 = inet_pton('::1');
		foreach ($ips as $ip) {
			if (str_starts_with($ip, '127.')) {
				return true;
			}

			try {
				$ip = inet_pton($ip);
				if ($ip === $loopback_v6) {
					return true;
				}
			} catch (NetworkException) {
				return true; // If we can't parse the IP, assume it's invalid and potentially localhost.
			}
		}

		return false;
	}
}