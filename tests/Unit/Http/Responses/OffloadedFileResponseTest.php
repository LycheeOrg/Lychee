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

namespace Tests\Unit\Http\Responses;

use App\Http\Responses\OffloadedFileResponse;
use App\Http\Responses\XAccelRedirect;
use Illuminate\Support\Facades\Config;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Request;
use Tests\AbstractTestCase;

/**
 * Feature 127: a file response hands the file to the web server when the
 * flag is on, and streams it from PHP otherwise
 * (FR-127-01, FR-127-02, FR-127-04, FR-127-06, ADR-127-01).
 */
class OffloadedFileResponseTest extends AbstractTestCase
{
	private const CONTENT = 'offloaded file content';

	private string $dir;
	private string $file;

	protected function setUp(): void
	{
		parent::setUp();
		$this->dir = sys_get_temp_dir() . '/lychee-xaccel-' . bin2hex(random_bytes(4));
		mkdir($this->dir);
		$this->file = $this->dir . '/my photo.jpg';
		file_put_contents($this->file, self::CONTENT);
	}

	protected function tearDown(): void
	{
		foreach (glob($this->dir . '/*') as $path) {
			unlink($path);
		}
		rmdir($this->dir);
		parent::tearDown();
	}

	public function testFlagOffStreamsTheFile(): void
	{
		Config::set('features.x-accel-redirect', false);

		$response = $this->prepared($this->file, Request::create('/file'));

		self::assertSame(200, $response->getStatusCode());
		self::assertFalse($response->headers->has('X-Accel-Redirect'));
		self::assertSame(self::CONTENT, $this->body($response));
	}

	public function testFlagUnsetStreamsTheFile(): void
	{
		Config::set('features.x-accel-redirect', null);

		$response = $this->prepared($this->file, Request::create('/file'));

		self::assertFalse($response->headers->has('X-Accel-Redirect'));
		self::assertSame(self::CONTENT, $this->body($response));
	}

	public function testFlagOnHandsTheFileToTheWebServer(): void
	{
		Config::set('features.x-accel-redirect', true);

		$response = $this->prepared($this->file, Request::create('/file'));

		self::assertSame(200, $response->getStatusCode());
		self::assertSame(XAccelRedirect::headerValue(realpath($this->file)), $response->headers->get('X-Accel-Redirect'));
		self::assertSame('0', $response->headers->get('Content-Length'));
		$streamed = new BinaryFileResponse($this->file);
		$streamed->prepare(Request::create('/file'));
		self::assertSame($streamed->headers->get('Content-Type'), $response->headers->get('Content-Type'));
		self::assertSame('', $this->body($response));
	}

	public function testFlagOnLeavesRangesToTheWebServer(): void
	{
		Config::set('features.x-accel-redirect', true);
		$request = Request::create('/file');
		$request->headers->set('Range', 'bytes=0-3');

		$response = $this->prepared($this->file, $request);

		self::assertSame(200, $response->getStatusCode());
		self::assertFalse($response->headers->has('Content-Range'));
		self::assertTrue($response->headers->has('X-Accel-Redirect'));
		self::assertSame('', $this->body($response));
	}

	public function testFlagOnKeepsNotModifiedFromPhp(): void
	{
		Config::set('features.x-accel-redirect', true);
		$request = Request::create('/file');
		$request->headers->set('If-None-Match', '"lychee"');
		$response = new OffloadedFileResponse($this->file);
		$response->setEtag('lychee');
		$response->isNotModified($request);

		$response->prepare($request);

		self::assertSame(304, $response->getStatusCode());
		self::assertFalse($response->headers->has('X-Accel-Redirect'));
	}

	public function testFlagOnIgnoresRequestSendfileHeaders(): void
	{
		Config::set('features.x-accel-redirect', true);

		$response = $this->prepared($this->file, $this->requestAskingForXSendfile());

		self::assertFalse($response->headers->has('X-Sendfile'));
		self::assertSame(XAccelRedirect::headerValue(realpath($this->file)), $response->headers->get('X-Accel-Redirect'));
	}

	public function testFlagOffIgnoresRequestSendfileHeaders(): void
	{
		Config::set('features.x-accel-redirect', false);

		$response = $this->prepared($this->file, $this->requestAskingForXSendfile());

		self::assertFalse($response->headers->has('X-Sendfile'));
		self::assertFalse($response->headers->has('X-Accel-Redirect'));
		self::assertSame(self::CONTENT, $this->body($response));
	}

	public function testSymbolicLinkHandsOverTheTarget(): void
	{
		Config::set('features.x-accel-redirect', true);
		$link = $this->dir . '/link.jpg';
		symlink($this->file, $link);

		$response = $this->prepared($link, Request::create('/file'));

		self::assertSame(XAccelRedirect::headerValue(realpath($this->file)), $response->headers->get('X-Accel-Redirect'));
	}

	private function prepared(string $path, Request $request): OffloadedFileResponse
	{
		$response = new OffloadedFileResponse($path);
		$response->prepare($request);

		return $response;
	}

	private function requestAskingForXSendfile(): Request
	{
		$request = Request::create('/file');
		$request->headers->set('X-Sendfile-Type', 'X-Sendfile');
		$request->headers->set('X-Accel-Mapping', '/=/evil/');

		return $request;
	}

	private function body(OffloadedFileResponse $response): string
	{
		ob_start();
		$response->sendContent();

		return (string) ob_get_clean();
	}
}
