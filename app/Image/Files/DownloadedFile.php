<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Image\Files;

use App\Assets\Features;
use App\DTO\PinnedUrlDTO;
use App\DTO\UrlValidatedDTO;
use App\Exceptions\Internal\LycheeAssertionError;
use App\Exceptions\MediaFileOperationException;
use App\Exceptions\MediaFileUnsupportedException;
use App\Facades\Helpers;
use App\Repositories\ConfigManager;
use App\Services\Image\FileExtensionService;
use App\Services\UrlValidation;
use function Safe\curl_exec;
use function Safe\curl_getinfo;
use function Safe\curl_init;
use Safe\Exceptions\CurlException;
use Safe\Exceptions\PcreException;
use Safe\Exceptions\UrlException;
use function Safe\fclose;
use function Safe\fopen;
use function Safe\fread;
use function Safe\ftruncate;
use function Safe\fwrite;
use function Safe\mime_content_type;
use function Safe\parse_url;
use function Safe\preg_match;
use function Safe\rewind;
use function Safe\stream_copy_to_stream;
use function Safe\tmpfile;

/**
 * Represents a temporary local file which has been downloaded.
 *
 * It provides the server-side MIME type in case the MIME type cannot be
 * inferred from the temporary, local copy of the file.
 */
final class DownloadedFile extends TemporaryLocalFile
{
	/** Overall time limit in seconds for a remote download. */
	private const DOWNLOAD_TIMEOUT = 60;
	private const MAX_REDIRECTS = 3;

	protected ?string $originalMimeType = null;

	/**
	 * @throws MediaFileOperationException
	 *
	 * @phpstan-ignore constructor.missingParentCall
	 */
	public function __construct(
		UrlValidatedDTO $url,
	) {
		Features::when(
			'use_fopen_for_url_imports',
			fn () => $this->downloadWithFopen($url),
			fn () => $this->downloadWithCurl($url));
	}

	/**
	 * Returns the MIME type of the file.
	 *
	 * @param bool $fallback_to_client_mime_type flag to use the provided MIME
	 *                                           type by client-side, if the
	 *                                           internal PHP mechanism detects
	 *                                           "application/octet-stream"
	 *
	 * @return string the MIME type
	 *
	 * @throws MediaFileOperationException
	 */
	public function getMimeType(bool $fallback_to_client_mime_type = true): string
	{
		parent::getMimeType();
		if ($this->cachedMimeType === 'application/octet-stream' && $fallback_to_client_mime_type) {
			return $this->originalMimeType ?? throw new LycheeAssertionError('The MIME type of the downloaded file could not be determined.');
		}

		return $this->cachedMimeType;
	}

	/**
	 * Download with fopen.
	 *
	 * The request goes to the IP address that passed validation, not to a fresh
	 * lookup of the host by the system resolver.
	 *
	 * @param UrlValidatedDTO $url
	 *
	 * @return void
	 *
	 * @throws MediaFileOperationException
	 * @throws MediaFileUnsupportedException
	 */
	private function downloadWithFopen(UrlValidatedDTO $url): void
	{
		try {
			/** @var string $path because we provide directly PHP_URL_PATH */
			$path = parse_url($url->url, PHP_URL_PATH);
			$basename = pathinfo($path, PATHINFO_FILENAME);
			$extension = '.' . pathinfo($path, PATHINFO_EXTENSION);

			$pinned = PinnedUrlDTO::fromValidatedUrl($url);

			$config_manager = resolve(ConfigManager::class);
			$opts = [
				'http' => [
					'follow_location' => !$config_manager->getValueAsBool('import_via_url_block_redirect'),
					'max_redirects' => 3,
					'timeout' => 10.0,
					'header' => 'Host: ' . $pinned->host_header,
				],
				'ssl' => [
					// Also used for SNI.
					'peer_name' => $pinned->peer_name,
				],
			];

			$context = stream_context_create($opts);
			$download_stream = fopen($pinned->url, 'rb', context: $context);
			$download_stream_data = stream_get_meta_data($download_stream);

			/** @var string|null $original_mime_type */
			$original_mime_type = null;
			// Find the server-side MIME type; the HTTP headers are part of
			// the protocol-specific meta-data of the stream handler
			foreach ($download_stream_data['wrapper_data'] as $http_header) {
				$original_mime_type = $this->extractMimeTypeFromHeader($http_header) ?? $original_mime_type;
				if ($original_mime_type !== null) {
					break;
				}
			}

			try {
				$temp = tmpfile();
				try {
					$this->copyBounded($download_stream, $temp, $config_manager->getValueAsByteSize('import_via_url_max_size'));
					rewind($temp);
					$this->writeDownloadedStream($temp, $basename, $extension, $original_mime_type);
				} finally {
					fclose($temp);
				}
			} finally {
				fclose($download_stream);
			}
			// @codeCoverageIgnoreStart
		} catch (\ErrorException|PcreException $e) {
			throw new MediaFileOperationException($e->getMessage(), $e);
		}
	}

	/**
	 * Download with curl.
	 *
	 * Redirects are followed here instead of by curl, so that each target goes
	 * through the same validation as the imported URL and the request is pinned
	 * to the address that passed it.
	 *
	 * @throws MediaFileOperationException
	 * @throws MediaFileUnsupportedException
	 */
	private function downloadWithCurl(UrlValidatedDTO $url): void
	{
		try {
			/** @var string $path because the URL has already been validated */
			$path = parse_url($url->url, PHP_URL_PATH);
			$basename = pathinfo($path, PATHINFO_FILENAME);
			$extension = '.' . pathinfo($path, PATHINFO_EXTENSION);

			$config_manager = resolve(ConfigManager::class);
			$follow_redirects = !$config_manager->getValueAsBool('import_via_url_block_redirect');
			$max_size = $config_manager->getValueAsByteSize('import_via_url_max_size');
			$url_validation = resolve(UrlValidation::class);

			$temp = tmpfile();
			$original_mime_type = null;

			try {
				$hop = $url;
				for ($redirects = 0; $hop !== null; $redirects++) {
					[$redirect_url, $original_mime_type] = $this->fetchWithCurl($hop, $temp, $max_size);
					$hop = $follow_redirects ? $this->validateRedirect($url_validation, $redirect_url, $redirects) : null;
				}

				rewind($temp);
				$this->writeDownloadedStream($temp, $basename, $extension, $original_mime_type);
			} finally {
				fclose($temp);
			}
		} catch (PcreException|CurlException|UrlException $e) {
			throw new MediaFileOperationException($e->getMessage(), $e);
		}
	}

	/**
	 * Copies the stream, aborting if the size or time limit is exceeded.
	 *
	 * @param resource $source
	 * @param resource $destination
	 * @param int      $max_size    maximum number of bytes to copy
	 *
	 * @throws MediaFileOperationException
	 */
	private function copyBounded($source, $destination, int $max_size): void
	{
		$deadline = time() + self::DOWNLOAD_TIMEOUT;
		$total = 0;
		while (!feof($source)) {
			$chunk = fread($source, 8192);
			$total += strlen($chunk);
			if ($total > $max_size) {
				throw new MediaFileOperationException('The remote file is too large (> ' . Helpers::getSymbolByQuantity($max_size) . ').');
			}
			if (time() > $deadline) {
				throw new MediaFileOperationException('The download took too long.');
			}
			fwrite($destination, $chunk);
		}
	}

	/**
	 * Fetch a single URL with curl, pinned to its validated address, without following redirects.
	 *
	 * @param UrlValidatedDTO $url
	 * @param resource        $temp     receives the response body, replacing any earlier content
	 * @param int             $max_size maximum number of bytes to download
	 *
	 * @return array{0:string|null,1:string|null} the redirect target, if the response is a redirect, and the server-side MIME type
	 *
	 * @throws MediaFileOperationException
	 * @throws CurlException
	 * @throws UrlException
	 */
	private function fetchWithCurl(UrlValidatedDTO $url, $temp, int $max_size): array
	{
		/** @var string $host because the URL has already been validated */
		$host = parse_url($url->url, PHP_URL_HOST);
		/** @var string $scheme because the URL has already been validated */
		$scheme = parse_url($url->url, PHP_URL_SCHEME);
		$port = parse_url($url->url, PHP_URL_PORT) ?? ($scheme === 'https' ? 443 : 80);
		$original_mime_type = null;

		ftruncate($temp, 0);
		rewind($temp);

		$ch = curl_init($url->url);
		curl_setopt_array($ch, [
			CURLOPT_RESOLVE => [$host . ':' . $port . ':' . $url->resolved_ip],
			CURLOPT_RETURNTRANSFER => false,
			CURLOPT_TIMEOUT => 10,
			CURLOPT_MAXFILESIZE => $max_size,
			CURLOPT_NOPROGRESS => false,
			CURLOPT_PROGRESSFUNCTION => fn ($_curl_handle, $_dl_total, $dl_now): int => $dl_now > $max_size ? 1 : 0,
			CURLOPT_FOLLOWLOCATION => false,
			CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
			CURLOPT_FILE => $temp,
			CURLOPT_HEADERFUNCTION => function ($_curl_handle, string $http_header) use (&$original_mime_type): int {
				$original_mime_type = $this->extractMimeTypeFromHeader($http_header) ?? $original_mime_type;

				return strlen($http_header);
			},
		]);

		if (curl_exec($ch) === false) {
			$error_message = curl_error($ch);
			throw new MediaFileOperationException($error_message !== '' ? $error_message : 'Could not download file.');
		}

		// The full info array is read because the CURLINFO_REDIRECT_URL option alone returns false when
		// there is no redirect, which Safe turns into an exception. curl resolves a relative Location.
		$info = curl_getinfo($ch);
		$redirect_url = $info['redirect_url'];

		return [$redirect_url !== '' ? $redirect_url : null, $original_mime_type];
	}

	/**
	 * Validate the target of a redirect like the imported URL itself.
	 *
	 * @return UrlValidatedDTO|null the next URL to fetch, or null when the response is not a redirect
	 *
	 * @throws MediaFileOperationException when the redirect must not be followed
	 */
	private function validateRedirect(UrlValidation $url_validation, ?string $redirect_url, int $redirects_followed): ?UrlValidatedDTO
	{
		if ($redirect_url === null) {
			return null;
		}

		if ($redirects_followed >= self::MAX_REDIRECTS) {
			throw new MediaFileOperationException('Too many redirects.');
		}

		$target = $url_validation->validate($redirect_url);
		if ($target->error !== null) {
			throw new MediaFileOperationException('Redirect target ' . $redirect_url . ' ' . $target->error);
		}
		if ($target->resolved_ip === null) {
			throw new MediaFileOperationException('Redirect target ' . $redirect_url . ' did not resolve to a valid IP address.');
		}

		return $target;
	}

	/**
	 * @param resource $download_stream
	 *
	 * @throws MediaFileOperationException
	 * @throws MediaFileUnsupportedException
	 */
	private function writeDownloadedStream($download_stream, string $basename, string $extension, ?string $original_mime_type): void
	{
		// When the URL doesn't contain the file's extension, the web server may or may have not set the
		// Content-Type correctly. If the Content-Type header has a value that we recognize, we consider it valid.
		// In all other cases we try to guess the file type.
		// File extension > Content-Type > Inferred MIME type
		$file_extension_service = resolve(FileExtensionService::class);
		if ($extension !== '.' && $file_extension_service->isSupportedOrAcceptedFileExtension($extension)) {
			parent::__construct($extension, $basename); // @phpstan-ignore constructor.call
			$this->originalMimeType = $original_mime_type;
			$this->write($download_stream);

			return;
		}
		if ($original_mime_type !== null && $file_extension_service->isSupportedMimeType($original_mime_type)) {
			$extension = $file_extension_service->getDefaultFileExtensionForMimeType($original_mime_type);
			parent::__construct($extension, $basename); // @phpstan-ignore constructor.call
			$this->originalMimeType = $original_mime_type;
			$this->write($download_stream);

			return;
		}

		$temp = tmpfile();
		try {
			stream_copy_to_stream($download_stream, $temp);
			rewind($temp);
			$detected_mime_type = mime_content_type($temp);

			if ($file_extension_service->isSupportedMimeType($detected_mime_type)) {
				$extension = $file_extension_service->getDefaultFileExtensionForMimeType($detected_mime_type);
				parent::__construct($extension, $basename); // @phpstan-ignore constructor.call
				$this->originalMimeType = $detected_mime_type;
				rewind($temp);
				$this->write($temp);

				return;
			}

			throw new MediaFileUnsupportedException(MediaFileUnsupportedException::DEFAULT_MESSAGE . ' (bad file type: ' . $detected_mime_type . ')');
		} finally {
			fclose($temp);
		}
	}

	/**
	 * @throws PcreException
	 */
	private function extractMimeTypeFromHeader(string $http_header): ?string
	{
		$matches = [];
		preg_match(
			'#^Content-Type: ([-a-z]+/[-a-z]+)#i',
			$http_header,
			$matches,
			PREG_UNMATCHED_AS_NULL
		);

		return count($matches) === 2 && !is_null($matches[1]) ? $matches[1] : null;
	}
}