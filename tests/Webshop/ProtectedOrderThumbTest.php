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

namespace Tests\Webshop;

use App\Enum\PurchasableLicenseType;
use App\Enum\PurchasableSizeVariantType;
use App\Models\AccessPermission;
use App\Models\Configs;
use App\Models\Purchasable;
use Tests\Feature_v2\Base\BaseApiWithDataTest;
use Tests\Traits\RequirePro;

/**
 * Order item thumbs of a protected photo (Feature 121, FR-121-08 C8, S-121-15).
 *
 * A guest buys `photo1` from `album1`, public without full-photo access, so
 * the photo is protected for them.
 */
class ProtectedOrderThumbTest extends BaseApiWithDataTest
{
	use RequirePro;

	private AccessPermission $public_album1;

	protected function setUp(): void
	{
		parent::setUp();
		$this->requirePro();
		Configs::set('grants_full_photo_access', '1');
		Configs::set('secure_image_link_enabled', '0');
		Configs::set('temporary_image_link_enabled', '0');
		$this->public_album1 = AccessPermission::factory()->public()->visible()->for_album($this->album1)->create(['grants_full_photo_access' => false]);
		Purchasable::factory()->forPhoto($this->photo1->id, $this->album1->id)->withPrices()->create();
	}

	protected function tearDown(): void
	{
		$this->resetPro();
		parent::tearDown();
	}

	public function testBasketThumbHidesThePath(): void
	{
		$thumb_url = $this->basketThumbUrl();

		self::assertStringContainsString('/image/', $thumb_url);
		self::assertStringNotContainsString('/uploads/', $thumb_url);
	}

	public function testBasketThumbKeepsItsStaticUrlWithFullPhotoAccess(): void
	{
		$this->public_album1->grants_full_photo_access = true;
		$this->public_album1->save();

		self::assertStringContainsString('/uploads/', $this->basketThumbUrl());
	}

	private function basketThumbUrl(): string
	{
		$order_id = $this->getJson('Shop/Basket/')->getCookie('basket_id')->getValue();
		$response = $this->withCookie('basket_id', $order_id)->postJson('Shop/Basket/Photo', [
			'photo_id' => $this->photo1->id,
			'album_id' => $this->album1->id,
			'size_variant' => PurchasableSizeVariantType::MEDIUM->value,
			'license_type' => PurchasableLicenseType::PERSONAL->value,
		]);
		$this->assertCreated($response);
		$thumb_url = $response->json('items.0.thumb_url');
		self::assertIsString($thumb_url, 'the item has a thumb');

		return $thumb_url;
	}
}
