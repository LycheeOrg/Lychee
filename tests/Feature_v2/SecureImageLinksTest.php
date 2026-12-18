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

namespace Tests\Feature_v2;

use App\Enum\StorageDiskType;
use App\Http\Responses\XAccelRedirect;
use App\Models\Configs;
use App\Services\TemporaryLinkSigner;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\Feature_v2\Base\BaseApiWithDataTest;

/**
 * Image URLs from the API to `/image` on a v8 instance (Feature 121, FR-121-06, FR-121-07, S-121-16).
 *
 * The files are not on disk: reaching `File not found` means the URL was
 * accepted (code, payload and path checks) and only the file was missing.
 * The X-Accel tests (Feature 127) store one on a faked uploads disk.
 */
class SecureImageLinksTest extends BaseApiWithDataTest
{
	protected function tearDown(): void
	{
		Configs::set('temporary_image_link_enabled', '0');
		Configs::set('temporary_image_link_when_logged_in', '0');
		Configs::set('secure_image_link_enabled', '0');
		parent::tearDown();
	}

	public function testTemporaryLinkUrlCarriesTheCode(): void
	{
		Configs::set('temporary_image_link_enabled', '1');

		$url = $this->mediumUrl();

		self::assertStringContainsString('/image/', $url);
		self::assertStringContainsString('x-mac=', $url);
		self::assertStringNotContainsString('signature=', $url);
		self::assertStringNotContainsString('expires=', $url);
		self::assertStringNotContainsString('/image/medium/', $url);

		$response = $this->get($url);
		$this->assertNotFound($response);
		$response->assertSeeText('File not found');
	}

	public function testTemporaryLinkUrlWithoutTheCodeIsRefused(): void
	{
		Configs::set('temporary_image_link_enabled', '1');

		$url = explode('?', $this->mediumUrl())[0];

		$this->assertUnauthorized($this->get($url));
		$this->assertUnauthorized($this->get($url . '?x-mac=000000000000'));
	}

	public function testSecureLinkUrlHasNoCode(): void
	{
		Configs::set('secure_image_link_enabled', '1');

		$url = $this->mediumUrl();

		self::assertStringContainsString('/image/', $url);
		self::assertStringNotContainsString('?', $url);

		$response = $this->get($url);
		$this->assertNotFound($response);
		$response->assertSeeText('File not found');
	}

	public function testOriginalOfFullAccessViewerGoesThroughImage(): void
	{
		Configs::set('temporary_image_link_enabled', '1');
		Configs::set('temporary_image_link_when_logged_in', '1');

		// The owner has full-photo access.
		$url = $this->actingAs($this->userLocked)->getJsonWithData('Album::photos', ['album_id' => $this->album4->id])->json('photos.0.size_variants.original.url');

		self::assertIsString($url);
		self::assertStringContainsString('/image/', $url);
		self::assertStringContainsString('x-mac=', $url);
		self::assertStringNotContainsString('/image/original/', $url);
	}

	private function mediumUrl(): string
	{
		$response = $this->getJsonWithData('Album::photos', ['album_id' => $this->album4->id]);
		$this->assertOk($response);
		$url = $response->json('photos.0.size_variants.medium.url');
		self::assertIsString($url);

		return $url;
	}

	private const STORED_PATH = 'xa/cc/stored.jpg';

	/**
	 * A file that exists on the (faked) uploads disk, and its encrypted
	 * `/image` URL with the current temporary-link code.
	 */
	private function storedImageUrl(): string
	{
		$this->storeImage();
		Configs::set('temporary_image_link_enabled', '1');

		return $this->imageUrl(self::STORED_PATH) . '?x-mac=' . resolve(TemporaryLinkSigner::class)->sign();
	}

	private function storeImage(): void
	{
		Storage::fake(StorageDiskType::LOCAL->value);
		Storage::disk(StorageDiskType::LOCAL->value)->put(self::STORED_PATH, 'stored-bytes');
	}

	private function imageUrl(string $path): string
	{
		return URL::route('image', ['path' => Crypt::encryptString($path)]);
	}

	private function xAccelValueOfStored(): string
	{
		return XAccelRedirect::headerValue(realpath(Storage::disk(StorageDiskType::LOCAL->value)->path(self::STORED_PATH)));
	}

	/**
	 * S-127-01: flag off, the bytes come from PHP (Feature 127).
	 */
	public function testFlagOffStreamsTheImage(): void
	{
		config(['features.x-accel-redirect' => false]);

		$response = $this->get($this->storedImageUrl());

		$this->assertOk($response);
		$response->assertHeaderMissing('X-Accel-Redirect');
		self::assertSame('stored-bytes', $response->streamedContent());
	}

	/**
	 * S-127-03: flag on, an `/image` URL with the temporary-link code hands
	 * the file to the web server.
	 */
	public function testFlagOnHandsTheImageWithCodeToTheWebServer(): void
	{
		config(['features.x-accel-redirect' => true]);

		$response = $this->get($this->storedImageUrl());

		$this->assertOk($response);
		self::assertSame($this->xAccelValueOfStored(), $response->headers->get('X-Accel-Redirect'));
		self::assertSame('', $response->streamedContent());
	}

	/**
	 * S-127-03: flag on, an `/image` URL under secure links hands the file
	 * to the web server.
	 */
	public function testFlagOnHandsTheSecureLinkImageToTheWebServer(): void
	{
		config(['features.x-accel-redirect' => true]);
		$this->storeImage();
		Configs::set('secure_image_link_enabled', '1');

		$response = $this->get($this->imageUrl(self::STORED_PATH));

		$this->assertOk($response);
		self::assertSame($this->xAccelValueOfStored(), $response->headers->get('X-Accel-Redirect'));
		self::assertSame('', $response->streamedContent());
	}

	/**
	 * S-127-06: a wrong code, a traversal and a missing file keep their
	 * errors and hand nothing over.
	 */
	public function testFlagOnErrorsHandNothingOver(): void
	{
		config(['features.x-accel-redirect' => true]);
		$code = explode('?x-mac=', $this->storedImageUrl())[1];

		$wrong_code = $this->get($this->imageUrl(self::STORED_PATH) . '?x-mac=000000000000');
		$this->assertUnauthorized($wrong_code);
		$wrong_code->assertHeaderMissing('X-Accel-Redirect');

		$traversal = $this->get($this->imageUrl('../.env') . '?x-mac=' . $code);
		$this->assertStatus($traversal, 418);
		$traversal->assertHeaderMissing('X-Accel-Redirect');

		$missing = $this->get($this->imageUrl('xa/cc/missing.jpg') . '?x-mac=' . $code);
		$this->assertNotFound($missing);
		$missing->assertHeaderMissing('X-Accel-Redirect');
	}

	/**
	 * S-127-07: `X-Sendfile-Type` / `X-Accel-Mapping` sent by the client
	 * change nothing.
	 */
	public function testFlagOnIgnoresClientSendfileHeaders(): void
	{
		config(['features.x-accel-redirect' => true]);

		$response = $this->get($this->storedImageUrl(), ['X-Sendfile-Type' => 'X-Sendfile', 'X-Accel-Mapping' => '/=/evil/']);

		$this->assertOk($response);
		$response->assertHeaderMissing('X-Sendfile');
		self::assertSame($this->xAccelValueOfStored(), $response->headers->get('X-Accel-Redirect'));
	}
}
