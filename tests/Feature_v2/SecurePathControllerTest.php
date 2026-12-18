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
use App\Models\Configs;
use App\Services\TemporaryLinkSigner;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Tests\Feature_v2\Base\BaseApiWithDataTest;

/**
 * `/image/{path}` on a v8 instance (Feature 121, FR-121-07).
 *
 * The test suite runs with `V8_ENABLED=true`, so the route serves
 * {@see \App\Http\Controllers\SecurePathController}.
 */
class SecurePathControllerTest extends BaseApiWithDataTest
{
	private const FILE = 'test121/ab/cd/file.jpg';
	private const CONTENT = '0123456789';

	protected function setUp(): void
	{
		parent::setUp();
		Storage::fake(StorageDiskType::LOCAL->value);
		Storage::disk(StorageDiskType::LOCAL->value)->put(self::FILE, self::CONTENT);
		$this->setLinks(secure: false, temporary: false);
	}

	protected function tearDown(): void
	{
		$this->setLinks(secure: false, temporary: false);
		Configs::set('temporary_image_link_when_logged_in', '0');
		Configs::set('temporary_image_link_when_admin', '0');
		parent::tearDown();
	}

	public function testServesEncryptedPathWithSecureLinksOff(): void
	{
		$response = $this->get($this->imageUrl(self::FILE));

		$this->assertOk($response);
		$this->assertServedFile($response);
	}

	public function testServesEncryptedPathWithSecureLinksOn(): void
	{
		$this->setLinks(secure: true, temporary: false);

		$response = $this->get($this->imageUrl(self::FILE));

		$this->assertOk($response);
		$this->assertServedFile($response);
	}

	public function testPlainPathIsForbidden(): void
	{
		$response = $this->get(URL::route('image', ['path' => self::FILE]));

		$this->assertForbidden($response);
		$response->assertSeeText('Invalid payload');
	}

	public function testLaravelSignatureIsIgnored(): void
	{
		$expired_url = URL::temporarySignedRoute('image', now()->subMinutes(10), ['path' => Crypt::encryptString(self::FILE)]);

		$response = $this->get($expired_url);

		$this->assertOk($response);
	}

	public function testRangeRequestIsPartial(): void
	{
		$response = $this->get($this->imageUrl(self::FILE), ['Range' => 'bytes=0-3']);

		$this->assertStatus($response, 206);
	}

	public function testTraversalIsRefused(): void
	{
		$response = $this->get($this->imageUrl('../.env'));

		$this->assertStatus($response, 418);
	}

	public function testMissingFileIsNotFound(): void
	{
		$response = $this->get($this->imageUrl('test121/ab/cd/missing.jpg'));

		$this->assertNotFound($response);
		$response->assertSeeText('File not found');
	}

	public function testGuestNeedsTheCodeUnderTemporaryLinks(): void
	{
		$this->setLinks(secure: false, temporary: true);
		$url = $this->imageUrl(self::FILE);

		$this->assertUnauthorized($this->get($url));
		$this->assertUnauthorized($this->get($url . '?x-mac=000000000000'));
		$this->assertUnauthorized($this->get($url, ['X-Mac' => '000000000000']));
	}

	public function testCodeInHeaderOrQuery(): void
	{
		$this->setLinks(secure: false, temporary: true);
		$url = $this->imageUrl(self::FILE);
		$code = resolve(TemporaryLinkSigner::class)->sign();

		$this->assertOk($this->get($url, ['X-Mac' => $code]));
		$this->assertOk($this->get($url . '?x-mac=' . $code));
	}

	public function testHeaderWinsOverQuery(): void
	{
		$this->setLinks(secure: false, temporary: true);
		$url = $this->imageUrl(self::FILE);
		$code = resolve(TemporaryLinkSigner::class)->sign();

		$this->assertOk($this->get($url . '?x-mac=000000000000', ['X-Mac' => $code]));
		$this->assertUnauthorized($this->get($url . '?x-mac=' . $code, ['X-Mac' => '000000000000']));
	}

	public function testCodeOfThePreviousStepIsAccepted(): void
	{
		$this->setLinks(secure: false, temporary: true);
		Configs::set('temporary_image_link_life_in_seconds', '60');
		$url = $this->imageUrl(self::FILE);
		$code = resolve(TemporaryLinkSigner::class)->sign();

		$this->travel(60)->seconds();
		$this->assertOk($this->get($url . '?x-mac=' . $code));

		$this->travel(60)->seconds();
		$this->assertUnauthorized($this->get($url . '?x-mac=' . $code));
	}

	public function testLoggedInUserFollowsWhenLoggedIn(): void
	{
		$this->setLinks(secure: false, temporary: true);
		Configs::set('temporary_image_link_when_logged_in', '0');

		$this->assertOk($this->actingAs($this->userMayUpload1)->get($this->imageUrl(self::FILE)));
	}

	public function testAdminFollowsWhenAdmin(): void
	{
		$this->setLinks(secure: false, temporary: true);
		Configs::set('temporary_image_link_when_logged_in', '0');
		Configs::set('temporary_image_link_when_admin', '1');
		$url = $this->imageUrl(self::FILE);
		$code = resolve(TemporaryLinkSigner::class)->sign();

		$this->assertUnauthorized($this->actingAs($this->admin)->get($url));
		$this->assertOk($this->actingAs($this->admin)->get($url . '?x-mac=' . $code));
	}

	private function imageUrl(string $path): string
	{
		return URL::route('image', ['path' => Crypt::encryptString($path)]);
	}

	private function setLinks(bool $secure, bool $temporary): void
	{
		Configs::set('secure_image_link_enabled', $secure ? '1' : '0');
		Configs::set('temporary_image_link_enabled', $temporary ? '1' : '0');
	}

	private function assertServedFile(\Illuminate\Testing\TestResponse $response): void
	{
		$base = $response->baseResponse;
		self::assertInstanceOf(BinaryFileResponse::class, $base);
		self::assertSame(self::CONTENT, file_get_contents($base->getFile()->getPathname()));
	}
}
