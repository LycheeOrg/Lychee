<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Metadata\C2pa;

use Illuminate\Support\Facades\Http;
use function Safe\file_put_contents;
use function Safe\mkdir;
use function Safe\openssl_x509_read;
use function Safe\preg_match_all;
use function Safe\preg_replace;
use function Safe\rename;
use function Safe\unlink;

/**
 * Downloads the official C2PA trust lists and puts them in place of the
 * ones in use (Feature 138, FR-138-07).
 *
 * The two lists (signing certificates, time-stamp authorities) are stored
 * one after the other in one file, the form `c2patool` takes. Nothing is
 * replaced unless both downloads hold at least one certificate, every
 * certificate is complete and every one parses: a truncated or mistaken download must never empty the
 * trust list, nor a page of HTML become one. The file is replaced by a
 * rename, so a validation running meanwhile reads the old list or the new.
 */
class TrustListRefresher
{
	private const string CERTIFICATE = '/-----BEGIN CERTIFICATE-----.+?-----END CERTIFICATE-----/s';
	private const string MARKER = '-----';

	public function __construct(
		private readonly TrustStore $trust_store,
	) {
	}

	/**
	 * @return array{0:int,1:int} certificates in the trust list and in the time-stamp list
	 *
	 * @throws TrustListRefreshException when a list cannot be fetched or is not what it should be; nothing was replaced
	 */
	public function refresh(): array
	{
		$trust_list = $this->download((string) config('c2pa.trust_list_url'));
		$tsa_list = $this->download((string) config('c2pa.tsa_trust_list_url'));

		$counts = [self::countCertificates($trust_list, 'trust list'), self::countCertificates($tsa_list, 'time-stamp list')];

		$this->replace(rtrim($trust_list) . "\n\n" . rtrim($tsa_list) . "\n");

		return $counts;
	}

	private function download(string $url): string
	{
		try {
			$response = Http::timeout((int) config('c2pa.refresh_timeout'))->get($url);
		} catch (\Throwable $e) {
			throw new TrustListRefreshException($url, 'request failed: ' . $e->getMessage());
		}

		if (!$response->successful()) {
			throw new TrustListRefreshException($url, 'HTTP status ' . $response->status());
		}

		$body = $response->body();
		if (strlen($body) > (int) config('c2pa.refresh_max_bytes')) {
			throw new TrustListRefreshException($url, 'the list is larger than expected');
		}

		return $body;
	}

	/**
	 * @throws TrustListRefreshException
	 */
	private static function countCertificates(string $pem, string $name): int
	{
		$count = preg_match_all(self::CERTIFICATE, $pem, $matches);
		if ($count === 0) {
			throw new TrustListRefreshException($name, 'the list holds no certificate');
		}
		// A PEM marker outside the complete certificates: one was cut.
		if (str_contains(preg_replace(self::CERTIFICATE, '', $pem), self::MARKER)) {
			throw new TrustListRefreshException($name, 'the list holds an incomplete certificate');
		}

		foreach ($matches[0] as $certificate) {
			if (!self::parses($certificate)) {
				throw new TrustListRefreshException($name, 'the list holds a certificate that does not parse');
			}
		}

		return $count;
	}

	private static function parses(string $certificate): bool
	{
		try {
			openssl_x509_read($certificate);

			return true;
		} catch (\Throwable) {
			return false;
		}
	}

	private function replace(string $anchors): void
	{
		$path = $this->trust_store->refreshedAnchorsPath();
		$directory = dirname($path);
		if (!is_dir($directory)) {
			mkdir($directory, 0o755, true);
		}

		$temporary = $path . '.' . bin2hex(random_bytes(6)) . '.tmp';
		try {
			file_put_contents($temporary, $anchors);
			rename($temporary, $path);
		} finally {
			// Still there only when one of the two failed.
			if (is_file($temporary)) {
				unlink($temporary);
			}
		}
	}
}
