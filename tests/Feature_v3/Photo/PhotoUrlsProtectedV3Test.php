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

namespace Tests\Feature_v3\Photo;

use App\Enum\SizeVariantType;
use App\Models\Configs;
use Illuminate\Testing\TestResponse;
use Tests\Feature_v3\Base\BaseApiWithDataTest;

/**
 * Direct tile URLs of protected photos (Feature 121, FR-121-05, S-121-10..12, S-121-23).
 *
 * `subPhoto4` sits in `subAlbum4`, public through `perm44`. With the grant
 * off, a guest has no full-photo access, so the photo is protected for them
 * and its tiles must load through `/Asset`.
 */
class PhotoUrlsProtectedV3Test extends BaseApiWithDataTest
{
	protected function setUp(): void
	{
		parent::setUp();
		Configs::set('grants_full_photo_access', '1');
		Configs::set('secure_image_link_enabled', '0');
		Configs::set('temporary_image_link_enabled', '0');
		$this->setAlbumGrant(false);
	}

	protected function tearDown(): void
	{
		Configs::set('temporary_image_link_enabled', '0');
		Configs::set('temporary_image_link_when_logged_in', '0');
		Configs::set('temporary_image_link_when_admin', '0');
		parent::tearDown();
	}

	public function testProtectedPhotoGetsNoDirectUrl(): void
	{
		$response = $this->urls();

		self::assertSame([$this->subPhoto4->id], $response->json('ids'));
		self::assertSame([null], $response->json('grid_urls'));
		self::assertSame([null], $response->json('thumb_urls'));
	}

	public function testFullPhotoAccessKeepsDirectUrls(): void
	{
		$this->setAlbumGrant(true);

		$this->assertDirect($this->urls());
	}

	public function testOwnerKeepsDirectUrls(): void
	{
		$this->assertDirect($this->actingAs($this->userLocked)->getJsonV3("Albums/{$this->subAlbum4->id}/Photos/urls", ['photo_ids' => [$this->subPhoto4->id]]));
	}

	public function testVideoKeepsDirectUrls(): void
	{
		$this->subPhoto4->mime_type = 'video/mp4';
		$this->subPhoto4->save();

		$this->assertDirect($this->urls());
	}

	public function testPhotoWithoutMediumKeepsDirectUrls(): void
	{
		$this->subPhoto4->size_variants()->whereIn('type', [SizeVariantType::MEDIUM, SizeVariantType::MEDIUM2X])->delete();

		$this->assertDirect($this->urls());
	}

	public function testAdminNeedingTheCodeGetsNoDirectUrl(): void
	{
		Configs::set('temporary_image_link_enabled', '1');
		Configs::set('temporary_image_link_when_logged_in', '0');
		Configs::set('temporary_image_link_when_admin', '1');

		$response = $this->actingAs($this->admin)->getJsonV3("Albums/{$this->subAlbum4->id}/Photos/urls", ['photo_ids' => [$this->subPhoto4->id]]);
		$this->assertOk($response);

		self::assertSame([null], $response->json('grid_urls'));
		self::assertSame([null], $response->json('thumb_urls'));
	}

	private function setAlbumGrant(bool $granted): void
	{
		$this->perm44->grants_full_photo_access = $granted;
		$this->perm44->save();
	}

	private function urls(): TestResponse
	{
		$response = $this->getJsonV3("Albums/{$this->subAlbum4->id}/Photos/urls", ['photo_ids' => [$this->subPhoto4->id]]);
		$this->assertOk($response);

		return $response;
	}

	private function assertDirect(TestResponse $response): void
	{
		$this->assertOk($response);
		self::assertStringContainsString('/uploads/', (string) $response->json('grid_urls.0'));
		self::assertStringContainsString('/uploads/', (string) $response->json('thumb_urls.0'));
	}
}
