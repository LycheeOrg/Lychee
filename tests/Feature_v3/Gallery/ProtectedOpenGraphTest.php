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

namespace Tests\Feature_v3\Gallery;

use App\Models\Configs;
use Illuminate\Support\Facades\DB;
use Tests\Feature_v3\Base\BaseApiWithDataTest;

/**
 * Link previews (`og:image`) of a protected photo (Feature 121, FR-121-08 C6, S-121-15).
 *
 * `subAlbum4` (public through `perm44`) holds `subPhoto4`. With the grant off,
 * a guest (crawlers included) has no full-photo access, so the photo is
 * protected for them.
 */
class ProtectedOpenGraphTest extends BaseApiWithDataTest
{
	private const KEYS = ['grants_full_photo_access', 'secure_image_link_enabled', 'temporary_image_link_enabled', 'sm_card_album_source', 'sm_card_image_url', 'use_album_compact_header'];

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
		Configs::set('use_album_compact_header', '0');
		DB::table('albums')->where('id', '=', $this->subAlbum4->id)->update(['header_id' => $this->subPhoto4->id, 'cover_id' => $this->subPhoto4->id]);
		$this->setAlbumGrant(false);
	}

	protected function tearDown(): void
	{
		foreach ($this->original as $key => $value) {
			if ($value !== null) {
				Configs::set($key, $value);
			}
		}
		parent::tearDown();
	}

	public function testAlbumHeaderPreviewHidesThePath(): void
	{
		Configs::set('sm_card_album_source', 'header');

		$this->assertHidden($this->ogImage('/gallery/' . $this->subAlbum4->id));
	}

	public function testAlbumCoverPreviewHidesThePath(): void
	{
		Configs::set('sm_card_album_source', 'cover');

		$this->assertHidden($this->ogImage('/gallery/' . $this->subAlbum4->id));
	}

	public function testPhotoPreviewHidesThePath(): void
	{
		$this->assertHidden($this->ogImage('/gallery/' . $this->subAlbum4->id . '/' . $this->subPhoto4->id));
	}

	public function testDefaultCardHidesThePath(): void
	{
		Configs::set('sm_card_image_url', $this->subPhoto4->id);

		$this->assertHidden($this->ogImage('/'));
	}

	public function testPhotoPreviewKeepsItsStaticUrlWithFullPhotoAccess(): void
	{
		$this->setAlbumGrant(true);

		self::assertStringContainsString('/uploads/', $this->ogImage('/gallery/' . $this->subAlbum4->id . '/' . $this->subPhoto4->id));
	}

	private function setAlbumGrant(bool $granted): void
	{
		$this->perm44->grants_full_photo_access = $granted;
		$this->perm44->save();
	}

	private function ogImage(string $page): string
	{
		$response = $this->get($page);
		$this->assertOk($response);
		$matches = [];
		self::assertSame(1, preg_match('#<meta property="og:image" content="([^"]*)"#', $response->getContent(), $matches), 'the page has an og:image');

		return html_entity_decode($matches[1]);
	}

	private function assertHidden(string $url): void
	{
		self::assertStringContainsString('/image/', $url);
		self::assertStringNotContainsString('/uploads/', $url);
	}
}
