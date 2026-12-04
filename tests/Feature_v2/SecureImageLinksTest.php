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

use App\Models\Configs;
use Tests\Feature_v2\Base\BaseApiWithDataTest;

/**
 * Image URLs from the API to `/image` on a v8 instance (Feature 121, FR-121-06, FR-121-07, S-121-16).
 *
 * The files are not on disk: reaching `File not found` means the URL was
 * accepted (code, payload and path checks) and only the file was missing.
 */
class SecureImageLinksTest extends BaseApiWithDataTest
{
	public function tearDown(): void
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
}
