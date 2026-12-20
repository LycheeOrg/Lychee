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

namespace Tests\Unit\Image\Files;

use App\DTO\UrlValidatedDTO;
use App\Exceptions\MediaFileOperationException;
use App\Exceptions\MediaFileUnsupportedException;
use App\Image\Files\DownloadedFile;
use App\Models\Configs;
use App\Repositories\ConfigManager;
use App\Services\UrlValidation;
use Tests\AbstractTestCase;
use Tests\Constants\TestConstants;

/**
 * Redirects in the curl download path, and the size limit of both download
 * paths, against PHP's built-in web server.
 *
 * The server listens on the loopback address, so the first hop is handed over
 * as already validated: only the redirect targets go through UrlValidation.
 */
class DownloadedFileRedirectTest extends AbstractTestCase
{
	private const SETTINGS = [
		'import_via_url_require_https',
		'import_via_url_forbidden_ports',
		'import_via_url_forbidden_local_ip',
		'import_via_url_forbidden_localhost',
		'import_via_url_block_redirect',
	];

	/** @var resource|null */
	private $server;
	private string $router = '';
	private int $port = 0;

	protected function setUp(): void
	{
		parent::setUp();

		foreach (self::SETTINGS as $key) {
			Configs::set($key, '0');
		}

		$this->startServer();
	}

	protected function tearDown(): void
	{
		if ($this->server !== null) {
			proc_terminate($this->server);
			proc_close($this->server);
		}
		if ($this->router !== '' && file_exists($this->router)) {
			unlink($this->router);
		}

		foreach (self::SETTINGS as $key) {
			Configs::set($key, '1');
		}
		Configs::set('import_via_url_max_size', '1GB');

		parent::tearDown();
	}

	public function testRedirectIsFollowed(): void
	{
		$file = new DownloadedFile($this->firstHop('/redirect?to=' . urlencode($this->serverUrl('/photo'))));

		self::assertSame(TestConstants::MIME_TYPE_IMG_JPEG, $file->getMimeType());
		self::assertSame(filesize(base_path(TestConstants::SAMPLE_FILE_NIGHT_IMAGE)), $file->getFilesize());
	}

	public function testRelativeRedirectIsFollowed(): void
	{
		$file = new DownloadedFile($this->firstHop('/redirect?to=/photo'));

		self::assertSame(TestConstants::MIME_TYPE_IMG_JPEG, $file->getMimeType());
	}

	public function testRedirectIsPinnedToItsValidatedAddress(): void
	{
		// The system resolver cannot find "pinned.invalid" (RFC 2606): the download only
		// succeeds if curl connects to the address that the redirect validation returned.
		$this->fakeDns(fn (string $hostname, int $type): array => $hostname === 'pinned.invalid' && $type === DNS_A ? [['ip' => '127.0.0.1']] : []);

		$file = new DownloadedFile($this->firstHop('/redirect?to=' . urlencode('http://pinned.invalid:' . $this->port . '/photo')));

		self::assertSame(TestConstants::MIME_TYPE_IMG_JPEG, $file->getMimeType());
	}

	public function testRedirectToUnresolvedHostIsRefused(): void
	{
		$this->fakeDns(fn (string $hostname, int $type): array => []);

		$this->expectException(MediaFileOperationException::class);
		$this->expectExceptionMessage('did not resolve to a valid IP address.');

		new DownloadedFile($this->firstHop('/redirect?to=' . urlencode('http://nowhere.invalid:' . $this->port . '/photo')));
	}

	public function testRedirectToPrivateAddressIsRefused(): void
	{
		Configs::set('import_via_url_forbidden_local_ip', '1');

		$this->expectException(MediaFileOperationException::class);
		$this->expectExceptionMessage('Redirect target ' . $this->serverUrl('/photo') . ' must not resolve to a private or reserved IP address.');

		new DownloadedFile($this->firstHop('/redirect?to=/photo'));
	}

	public function testRedirectToForbiddenSchemeIsRefused(): void
	{
		Configs::set('import_via_url_require_https', '1');

		$this->expectException(MediaFileOperationException::class);
		$this->expectExceptionMessage('must be a valid HTTPS URL.');

		new DownloadedFile($this->firstHop('/redirect?to=/photo'));
	}

	public function testTooManyRedirectsAreRefused(): void
	{
		$this->expectException(MediaFileOperationException::class);
		$this->expectExceptionMessage('Too many redirects.');

		new DownloadedFile($this->firstHop('/loop'));
	}

	public function testRedirectIsNotFollowedWhenBlocked(): void
	{
		Configs::set('import_via_url_block_redirect', '1');

		// The body of the redirect response itself is not an image.
		$this->expectException(MediaFileUnsupportedException::class);

		new DownloadedFile($this->firstHop('/redirect?to=/photo'));
	}

	public function testCurlDownloadAboveMaxSizeIsRefused(): void
	{
		// The night sample weighs about 20 MB.
		Configs::set('import_via_url_max_size', '1MB');

		$this->assertThrows(
			fn (): DownloadedFile => new DownloadedFile($this->firstHop('/photo')),
			MediaFileOperationException::class,
			'Exceeded the maximum allowed file size (1048576)'
		);
	}

	public function testFopenDownloadAboveMaxSizeIsRefused(): void
	{
		config(['features.use_fopen_for_url_imports' => true]);
		Configs::set('import_via_url_max_size', '1MB');

		$this->assertThrows(
			fn (): DownloadedFile => new DownloadedFile($this->firstHop('/photo')),
			MediaFileOperationException::class,
			'The remote file is too large (> 1.00 MB).'
		);
	}

	public function testFopenDownloadBelowMaxSizeIsAccepted(): void
	{
		config(['features.use_fopen_for_url_imports' => true]);
		Configs::set('import_via_url_max_size', '50MB');

		$file = new DownloadedFile($this->firstHop('/photo'));

		self::assertSame(filesize(base_path(TestConstants::SAMPLE_FILE_NIGHT_IMAGE)), $file->getFilesize());
	}

	private function fakeDns(\Closure $dns_get_record): void
	{
		$this->app->instance(UrlValidation::class, new UrlValidation(resolve(ConfigManager::class), $dns_get_record));
	}

	private function firstHop(string $path): UrlValidatedDTO
	{
		return new UrlValidatedDTO(url: $this->serverUrl($path), resolved_ip: '127.0.0.1', error: null);
	}

	private function serverUrl(string $path): string
	{
		return 'http://127.0.0.1:' . $this->port . $path;
	}

	private function startServer(): void
	{
		// Let the OS pick a free port.
		$probe = stream_socket_server('tcp://127.0.0.1:0');
		self::assertNotFalse($probe);
		$this->port = (int) substr(strrchr((string) stream_socket_get_name($probe, false), ':'), 1);
		fclose($probe);

		$this->router = sys_get_temp_dir() . '/lychee-redirect-router-' . bin2hex(random_bytes(6)) . '.php';
		file_put_contents($this->router, '<?php
$path = parse_url($_SERVER["REQUEST_URI"], PHP_URL_PATH);
if ($path === "/redirect") {
	header("Location: " . $_GET["to"], true, 302);
	echo "moved";
} elseif ($path === "/loop") {
	header("Location: /loop", true, 302);
} elseif ($path === "/photo") {
	header("Content-Type: image/jpeg");
	readfile(' . var_export(base_path(TestConstants::SAMPLE_FILE_NIGHT_IMAGE), true) . ');
} else {
	http_response_code(404);
}
');

		$server = proc_open(
			[PHP_BINARY, '-S', '127.0.0.1:' . $this->port, $this->router],
			[1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']],
			$pipes,
		);
		self::assertNotFalse($server);
		$this->server = $server;

		for ($attempt = 0; $attempt < 50; $attempt++) {
			$connection = @fsockopen('127.0.0.1', $this->port);
			if ($connection !== false) {
				fclose($connection);

				return;
			}
			usleep(100_000);
		}
		self::fail('The test web server did not start.');
	}
}
