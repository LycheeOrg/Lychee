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

namespace Tests\Feature_v3\Landing;

use App\Models\Configs;
use Tests\Feature_v3\Base\BaseApiWithDataTest;
use Tests\Traits\RequireSE;

/**
 * Landing page images of protected photos (Feature 121, FR-121-08 C4, S-121-15).
 *
 * `album4` (public through `perm4`) holds `photo4`, `subAlbum4` (public
 * through `perm44`) holds `subPhoto4`. With the grants off, a guest has no
 * full-photo access, so both photos are protected for them.
 */
class ProtectedLandingTest extends BaseApiWithDataTest
{
	use RequireSE;

	private const KEYS = [
		'grants_full_photo_access', 'secure_image_link_enabled', 'temporary_image_link_enabled',
		'landing_background_landscape_mode', 'landing_background_landscape',
		'landing_featured_items_enabled', 'landing_featured_items_mode', 'landing_featured_items_count',
	];

	/** @var array<string,string|null> */
	private array $original = [];

	protected function setUp(): void
	{
		parent::setUp();
		foreach (self::KEYS as $key) {
			$this->original[$key] = Configs::query()->where('key', '=', $key)->value('value');
		}
		Configs::set('grants_full_photo_access', '1');
		Configs::set('secure_image_link_enabled', '0');
		Configs::set('temporary_image_link_enabled', '0');
		$this->album4->cover_id = $this->photo4->id;
		$this->album4->save();
		$this->subAlbum4->cover_id = $this->subPhoto4->id;
		$this->subAlbum4->save();
		$this->setGrants(false);
	}

	protected function tearDown(): void
	{
		foreach ($this->original as $key => $value) {
			if ($value !== null) {
				Configs::set($key, $value);
			}
		}
		$this->resetSe();
		parent::tearDown();
	}

	public function testBackgroundByPhotoIdHidesThePath(): void
	{
		$this->setBackground('photo_id', $this->subPhoto4->id);

		$this->assertHidden($this->landing()['landing_background_landscape']);
	}

	public function testBackgroundFromAlbumHidesThePath(): void
	{
		$this->setBackground('random_from_album', $this->subAlbum4->id);

		$this->assertHidden($this->landing()['landing_background_landscape']);
	}

	public function testBackgroundKeepsItsStaticUrlWithFullPhotoAccess(): void
	{
		$this->setGrants(true);
		$this->setBackground('photo_id', $this->subPhoto4->id);

		self::assertStringContainsString('/uploads/', $this->landing()['landing_background_landscape']);
	}

	public function testFeaturedItemsHideThePath(): void
	{
		$this->enableFeaturedItems();

		$items = $this->landing()['featured_items'];
		self::assertNotCount(0, $items);
		foreach ($items as $item) {
			$this->assertHidden($item['thumb_url']);
			$this->assertHidden($item['thumb_url_2x']);
		}
	}

	public function testFeaturedItemsKeepStaticUrlsWithFullPhotoAccess(): void
	{
		$this->setGrants(true);
		$this->enableFeaturedItems();

		$items = $this->landing()['featured_items'];
		self::assertNotCount(0, $items);
		foreach ($items as $item) {
			self::assertStringContainsString('/uploads/', $item['thumb_url']);
		}
	}

	private function setGrants(bool $granted): void
	{
		foreach ([$this->perm4, $this->perm44] as $perm) {
			$perm->grants_full_photo_access = $granted;
			$perm->save();
		}
	}

	private function setBackground(string $mode, string $value): void
	{
		Configs::set('landing_background_landscape_mode', $mode);
		Configs::set('landing_background_landscape', $value);
	}

	private function enableFeaturedItems(): void
	{
		$this->requireSe();
		Configs::set('landing_featured_items_enabled', '1');
		Configs::set('landing_featured_items_mode', 'automatic');
		Configs::set('landing_featured_items_count', '6');
	}

	/**
	 * @return array<string,mixed>
	 */
	private function landing(): array
	{
		$response = $this->getJson('LandingPage');
		$this->assertOk($response);

		return $response->json();
	}

	private function assertHidden(mixed $url): void
	{
		self::assertIsString($url);
		self::assertStringContainsString('/image/', $url);
		self::assertStringNotContainsString('/uploads/', $url);
	}
}
