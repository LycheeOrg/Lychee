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

namespace Tests\Unit\Services;

use App\Enum\SizeVariantType;
use App\Enum\StorageDiskType;
use App\Models\Configs;
use App\Models\User;
use App\Services\TemporaryLinkSigner;
use App\Services\UrlGenerator;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Tests\AbstractTestCase;

/**
 * Image URLs on v8 (Feature 121, FR-121-06, S-121-16, S-121-23).
 */
class UrlGeneratorV8Test extends AbstractTestCase
{
	use DatabaseTransactions;

	private const SHORT_PATH = 'medium/ab/cd/stem.jpg';

	protected function setUp(): void
	{
		parent::setUp();
		config(['features.v8' => true]);
		$this->setLinks(secure: false, temporary: false);
		Configs::set('temporary_image_link_when_logged_in', '0');
		Configs::set('temporary_image_link_when_admin', '0');
	}

	public function testNothingOnGivesTheStaticUrl(): void
	{
		self::assertSame(Storage::disk(StorageDiskType::LOCAL->value)->url(self::SHORT_PATH), $this->url());
	}

	public function testSecureLinksGiveAnEncryptedPathWithoutCode(): void
	{
		$this->setLinks(secure: true, temporary: false);

		$url = $this->url();

		self::assertSame(self::SHORT_PATH, $this->decryptedPath($url));
		self::assertSame([], $this->queryOf($url));
	}

	public function testTemporaryLinkGivesAnEncryptedPathWithTheCode(): void
	{
		$this->setLinks(secure: false, temporary: true);

		$url = $this->url();

		self::assertSame(self::SHORT_PATH, $this->decryptedPath($url));
		$query = $this->queryOf($url);
		self::assertSame(['x-mac'], array_keys($query));
		self::assertTrue(resolve(TemporaryLinkSigner::class)->verify($query['x-mac']));
	}

	public function testLoggedInUserWithoutTemporaryLinkGetsTheStaticUrl(): void
	{
		$this->setLinks(secure: false, temporary: true);
		$this->actingAs(User::factory()->make());

		self::assertSame(Storage::disk(StorageDiskType::LOCAL->value)->url(self::SHORT_PATH), $this->url());
	}

	public function testAdminUnderWhenAdminGetsTheCode(): void
	{
		$this->setLinks(secure: false, temporary: true);
		Configs::set('temporary_image_link_when_admin', '1');
		$this->actingAs(User::factory()->may_administrate()->make());

		$url = $this->url();

		self::assertSame(self::SHORT_PATH, $this->decryptedPath($url));
		self::assertArrayHasKey('x-mac', $this->queryOf($url));
	}

	public function testHiddenPathIsEncryptedWithNothingOn(): void
	{
		$url = $this->url(hide_path: true);

		self::assertSame(self::SHORT_PATH, $this->decryptedPath($url));
		self::assertSame([], $this->queryOf($url));
	}

	public function testHiddenPathUnderTemporaryLinkCarriesTheCode(): void
	{
		$this->setLinks(secure: false, temporary: true);

		$url = $this->url(hide_path: true);

		self::assertSame(self::SHORT_PATH, $this->decryptedPath($url));
		self::assertArrayHasKey('x-mac', $this->queryOf($url));
	}

	public function testV8OffIgnoresTheHiddenPath(): void
	{
		config(['features.v8' => false]);

		self::assertSame(Storage::disk(StorageDiskType::LOCAL->value)->url(self::SHORT_PATH), $this->url(hide_path: true));
	}

	public function testV8OffKeepsLaravelSignedUrls(): void
	{
		config(['features.v8' => false]);
		$this->setLinks(secure: false, temporary: true);

		$url = $this->url();

		self::assertStringContainsString('/image/' . self::SHORT_PATH, $url);
		self::assertArrayHasKey('signature', $this->queryOf($url));
	}

	private function url(bool $hide_path = false): string
	{
		return resolve(UrlGenerator::class)->pathToUrl(self::SHORT_PATH, StorageDiskType::LOCAL->value, SizeVariantType::MEDIUM, $hide_path);
	}

	private function decryptedPath(string $url): string
	{
		$path = (string) parse_url($url, PHP_URL_PATH);
		self::assertStringStartsWith('/image/', $path);

		return Crypt::decryptString(rawurldecode(substr($path, strlen('/image/'))));
	}

	/**
	 * @return array<string,string>
	 */
	private function queryOf(string $url): array
	{
		parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

		/** @var array<string,string> $query */
		return $query;
	}

	private function setLinks(bool $secure, bool $temporary): void
	{
		Configs::set('secure_image_link_enabled', $secure ? '1' : '0');
		Configs::set('temporary_image_link_enabled', $temporary ? '1' : '0');
	}
}
