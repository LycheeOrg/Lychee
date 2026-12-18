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

namespace Tests\Feature_v3\Album;

use App\Models\Configs;
use Illuminate\Support\Facades\DB;
use Tests\Feature_v3\Base\BaseApiWithDataTest;

/**
 * Album header of a protected photo (Feature 121, FR-121-08 C3, S-121-15).
 *
 * `subAlbum4` (public through `perm44`) gets `subPhoto4` as header. With the
 * grant off, a guest has no full-photo access, so the header is protected.
 */
class ProtectedHeaderTest extends BaseApiWithDataTest
{
	protected function setUp(): void
	{
		parent::setUp();
		Configs::set('grants_full_photo_access', '1');
		Configs::set('secure_image_link_enabled', '0');
		Configs::set('temporary_image_link_enabled', '0');
		Configs::set('use_album_compact_header', '0');
		DB::table('albums')->where('id', '=', $this->subAlbum4->id)->update(['header_id' => $this->subPhoto4->id]);
		$this->setAlbumGrant(false);
	}

	public function testGuestWithoutFullPhotoAccessGetsAHiddenHeader(): void
	{
		$url = $this->headUrl();

		self::assertStringContainsString('/image/', $url);
		self::assertStringNotContainsString('/uploads/', $url);
	}

	public function testFullPhotoAccessKeepsTheStaticHeader(): void
	{
		$this->setAlbumGrant(true);

		self::assertStringContainsString('/uploads/', $this->headUrl());
	}

	public function testOwnerKeepsTheStaticHeader(): void
	{
		$this->actingAs($this->userLocked);

		self::assertStringContainsString('/uploads/', $this->headUrl());
	}

	private function setAlbumGrant(bool $granted): void
	{
		$this->perm44->grants_full_photo_access = $granted;
		$this->perm44->save();
	}

	private function headUrl(): string
	{
		$response = $this->getJsonWithData('Album::head', ['album_id' => $this->subAlbum4->id]);
		$this->assertOk($response);
		$url = $response->json('resource.preFormattedData.url');
		self::assertIsString($url, 'the album has a header');

		return $url;
	}
}
