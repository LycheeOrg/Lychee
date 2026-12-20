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
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\Feature_v2\Base\BaseApiWithDataTest;

/**
 * `/image` on an instance with v8 off (Feature 121, FR-121-07, S-121-20).
 *
 * The suite runs with `V8_ENABLED=true`: the web routes are loaded again with
 * v8 off, so `image` points at the legacy controller, and URLs are built the
 * legacy way.
 */
class SecureImageLinksLegacyTest extends BaseApiWithDataTest
{
	protected function setUp(): void
	{
		parent::setUp();
		config(['features.v8' => false]);
		Route::middleware('web')->group(base_path('routes/web_v2.php'));
		Route::getRoutes()->refreshNameLookups();
	}

	private function setSecureLink(): void
	{
		Configs::set('secure_image_link_enabled', '1');
	}

	private function setTemporaryLink(): void
	{
		Configs::set('temporary_image_link_enabled', '1');
	}

	protected function tearDown(): void
	{
		Configs::set('temporary_image_link_enabled', '0');
		Configs::set('secure_image_link_enabled', '0');
		parent::tearDown();
	}

	public function testSignedImage(): void
	{
		$this->setTemporaryLink();
		$response = $this->getJsonWithData('Album::photos', ['album_id' => $this->album4->id]);
		$this->assertOk($response);
		$url = $response->json('photos.0.size_variants.medium.url');
		$this->assertStringContainsString('/image/medium/', $url);

		$response = $this->get($url);
		$this->assertNotFound($response);
		$response->assertSeeText('File not found'); // We mocked the file !
	}

	public function testExpiredSignature(): void
	{
		$this->setTemporaryLink();
		$expired_url = URL::temporarySignedRoute('image', now()->subMinutes(10), ['path' => 'c3/3d/c661c594a5a781cd44db06828783.png']);
		$response = $this->get($expired_url);
		$this->assertForbidden($response);
		$response->assertSeeText('Link expired');
	}

	public function testBrokenSignature(): void
	{
		$this->setTemporaryLink();
		$response = $this->getJsonWithData('Album::photos', ['album_id' => $this->album4->id]);
		$this->assertOk($response);
		$url = $response->json('photos.0.size_variants.medium.url');
		$this->assertStringContainsString('/image/medium/', $url);

		$unsigned_url = explode('?', $url)[0];
		$response = $this->get($unsigned_url);
		$this->assertForbidden($response);
	}

	public function testBrokenSignature2(): void
	{
		$this->setTemporaryLink();
		$response = $this->getJsonWithData('Album::photos', ['album_id' => $this->album4->id]);
		$this->assertOk($response);
		$url = $response->json('photos.0.size_variants.medium.url');
		$this->assertStringContainsString('/image/medium/', $url);

		$unsigned_url = explode('?', $url)[0];
		$response = $this->get($unsigned_url . '?signature=broken_signature');
		$this->assertForbidden($response);
	}

	public function testEncryptedImages(): void
	{
		$this->setSecureLink();

		$response = $this->getJsonWithData('Album::photos', ['album_id' => $this->album4->id]);
		$this->assertOk($response);
		$url = $response->json('photos.0.size_variants.medium.url');
		$this->assertStringContainsString('/image/', $url);

		$response = $this->get($url);
		$this->assertNotFound($response);
		$response->assertSeeText('File not found'); // We mocked the file !
	}

	public function testBrokenEncryption(): void
	{
		$this->setSecureLink();
		$broken_url = URL::route('image', ['path' => 'broken_path']);
		$response = $this->get($broken_url);
		$this->assertForbidden($response);
		$response->assertSeeText('Invalid payload');
	}

	public function testDisabledSecureImageLinkIsForbidden(): void
	{
		Configs::set('temporary_image_link_enabled', '0');
		Configs::set('secure_image_link_enabled', '0');

		$broken_url = URL::route('image', ['path' => 'broken_path']);
		$response = $this->get($broken_url);
		$this->assertUnauthorized($response);
	}

	public function testPathTraversalIsForbidden(): void
	{
		$this->setTemporaryLink();
		$path = URL::route('image', ['path' => 'c3/3d/c661c594a5a781cd44db06828783.png']);
		$traversal_path = str_replace('c3/3d/c661c594a5a781cd44db06828783.png', '../.env', $path);
		$response = $this->actingAs($this->userMayUpload1)->get($traversal_path);
		$this->assertStatus($response, 418);
	}

	private const STORED_PATH = 'xa/cc/stored.jpg';

	/**
	 * A file that exists on the (faked) uploads disk, and its temporary
	 * signed `/image` URL.
	 */
	private function storedImageUrl(): string
	{
		Storage::fake(StorageDiskType::LOCAL->value);
		Storage::disk(StorageDiskType::LOCAL->value)->put(self::STORED_PATH, 'stored-bytes');
		$this->setTemporaryLink();

		return URL::temporarySignedRoute('image', now()->addMinutes(5), ['path' => self::STORED_PATH]);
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
	 * S-127-03: flag on, a signed `/image` URL hands the file to the web
	 * server.
	 */
	public function testFlagOnHandsTheSignedImageToTheWebServer(): void
	{
		config(['features.x-accel-redirect' => true]);

		$response = $this->get($this->storedImageUrl());

		$this->assertOk($response);
		self::assertSame($this->xAccelValueOfStored(), $response->headers->get('X-Accel-Redirect'));
		self::assertSame('', $response->streamedContent());
	}

	/**
	 * S-127-03: flag on, an encrypted `/image` URL hands the file to the web
	 * server.
	 */
	public function testFlagOnHandsTheEncryptedImageToTheWebServer(): void
	{
		config(['features.x-accel-redirect' => true]);
		Storage::fake(StorageDiskType::LOCAL->value);
		Storage::disk(StorageDiskType::LOCAL->value)->put(self::STORED_PATH, 'stored-bytes');
		$this->setSecureLink();

		$response = $this->get(URL::route('image', ['path' => Crypt::encryptString(self::STORED_PATH)]));

		$this->assertOk($response);
		self::assertSame($this->xAccelValueOfStored(), $response->headers->get('X-Accel-Redirect'));
		self::assertSame('', $response->streamedContent());
	}

	/**
	 * S-127-06: expired links and missing files keep their errors and hand
	 * nothing over.
	 */
	public function testFlagOnErrorsHandNothingOver(): void
	{
		config(['features.x-accel-redirect' => true]);
		$this->storedImageUrl();

		$expired = $this->get(URL::temporarySignedRoute('image', now()->subMinutes(10), ['path' => self::STORED_PATH]));
		$this->assertForbidden($expired);
		$expired->assertHeaderMissing('X-Accel-Redirect');

		$missing = $this->get(URL::temporarySignedRoute('image', now()->addMinutes(5), ['path' => 'xa/cc/missing.jpg']));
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
