<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\DTO;

use App\Exceptions\Internal\LycheeLogicException;
use function Safe\parse_url;

/**
 * A validated URL rewritten to reach the address that passed validation.
 *
 * PHP streams resolve the host of the URL they are given, so the host is
 * replaced by the validated IP address. The original host name is still sent
 * as the Host header and checked against the TLS certificate.
 */
final class PinnedUrlDTO
{
	public function __construct(
		public readonly string $url,
		public readonly string $host_header,
		public readonly string $peer_name,
	) {
	}

	/**
	 * @throws LycheeLogicException when the URL did not resolve to an address
	 */
	public static function fromValidatedUrl(UrlValidatedDTO $validated): self
	{
		$ip = $validated->resolved_ip ?? throw new LycheeLogicException('A URL must be resolved to an IP address before it can be fetched.');

		/** @var array{scheme:string,host:string,port?:int<0,65535>,user?:string,pass?:string,path?:string,query?:string} $parts because the URL has already been validated */
		$parts = parse_url($validated->url);

		$port = isset($parts['port']) ? ':' . $parts['port'] : '';
		$user_info = isset($parts['user']) ? $parts['user'] . (isset($parts['pass']) ? ':' . $parts['pass'] : '') . '@' : '';
		$ip_host = str_contains($ip, ':') ? '[' . $ip . ']' : $ip;
		$query = isset($parts['query']) ? '?' . $parts['query'] : '';

		return new self(
			url: $parts['scheme'] . '://' . $user_info . $ip_host . $port . ($parts['path'] ?? '') . $query,
			host_header: $parts['host'] . $port,
			peer_name: trim($parts['host'], '[]'),
		);
	}
}
