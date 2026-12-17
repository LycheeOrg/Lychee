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
use App\Models\Purchasable;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use Tests\Feature_v2\Base\BaseApiWithDataTest;
use Tests\Traits\RequirePro;

/**
 * Only photos and albums the caller may access can be added to a basket.
 *
 * Fixture reminder:
 * - album1 (photo1) is private, owned by userMayUpload1 and shared with userMayUpload2.
 * - album3 (photo3) is private, owned by userNoUpload.
 * - album4 (photo4) and its child subAlbum4 (subPhoto4) are public.
 */
class BasketAccessTest extends BaseApiWithDataTest
{
	use RequirePro;

	protected function setUp(): void
	{
		parent::setUp();
		$this->requirePro();

		Purchasable::factory()->forPhoto($this->photo1->id, $this->album1->id)->withPrices()->create();
		Purchasable::factory()->forPhoto($this->photo3->id, $this->album3->id)->withPrices()->create();
		Purchasable::factory()->forAlbum($this->album4->id)->withPrices()->create();
		Purchasable::factory()->forAlbum($this->subAlbum4->id)->withPrices()->create();
	}

	protected function tearDown(): void
	{
		$this->resetPro();
		parent::tearDown();
	}

	public function testGuestCannotAddPhotoFromPrivateAlbum(): void
	{
		$response = $this->addPhoto(null, $this->photo3->id, $this->album3->id);

		$this->assertUnauthorized($response);
		$this->assertDatabaseMissing('order_items', ['photo_id' => $this->photo3->id]);
	}

	public function testUserCannotAddPhotoFromUnsharedAlbum(): void
	{
		$response = $this->addPhoto($this->userMayUpload1, $this->photo3->id, $this->album3->id);

		$this->assertForbidden($response);
		$this->assertDatabaseMissing('order_items', ['photo_id' => $this->photo3->id]);
	}

	public function testGuestCannotAddPhotoFromLockedAlbum(): void
	{
		$this->lockAlbum4();

		$response = $this->addPhoto(null, $this->photo4->id, $this->album4->id);

		$this->assertUnauthorized($response);
		$this->assertDatabaseMissing('order_items', ['photo_id' => $this->photo4->id]);
	}

	public function testCannotAddPhotoThroughAnAlbumItDoesNotBelongTo(): void
	{
		// album4 is public, but photo3 is not in album4.
		$response = $this->addPhoto(null, $this->photo3->id, $this->album4->id);

		$this->assertUnauthorized($response);
		$this->assertDatabaseMissing('order_items', ['photo_id' => $this->photo3->id]);
	}

	public function testGuestCanAddPhotoFromPublicAlbum(): void
	{
		$response = $this->addPhoto(null, $this->photo4->id, $this->album4->id);

		$this->assertCreated($response);
		$response->assertJsonPath('items.0.photo_id', $this->photo4->id);
	}

	public function testOwnerCanAddPhotoFromPrivateAlbum(): void
	{
		$response = $this->addPhoto($this->userNoUpload, $this->photo3->id, $this->album3->id);

		$this->assertCreated($response);
		$response->assertJsonPath('items.0.photo_id', $this->photo3->id);
	}

	public function testSharedUserCanAddPhotoFromSharedAlbum(): void
	{
		$response = $this->addPhoto($this->userMayUpload2, $this->photo1->id, $this->album1->id);

		$this->assertCreated($response);
		$response->assertJsonPath('items.0.photo_id', $this->photo1->id);
	}

	public function testGuestCannotAddPrivateAlbum(): void
	{
		$response = $this->addAlbum(null, $this->album3->id, false);

		$this->assertUnauthorized($response);
		$this->assertDatabaseMissing('order_items', ['album_id' => $this->album3->id]);
	}

	public function testUserCannotAddUnsharedAlbum(): void
	{
		$response = $this->addAlbum($this->userMayUpload1, $this->album3->id, true);

		$this->assertForbidden($response);
		$this->assertDatabaseMissing('order_items', ['album_id' => $this->album3->id]);
	}

	public function testGuestCannotAddLockedAlbum(): void
	{
		$this->lockAlbum4();

		$response = $this->addAlbum(null, $this->album4->id, true);

		$this->assertUnauthorized($response);
		$this->assertDatabaseMissing('order_items', ['album_id' => $this->album4->id]);
	}

	public function testGuestAddingAlbumWithSubalbumsStaysInSubtree(): void
	{
		$response = $this->addAlbum(null, $this->album4->id, true);

		$this->assertCreated($response);
		$this->assertItemsAreExactly($response, [$this->photo4->id, $this->subPhoto4->id]);
	}

	public function testAdminAddingAlbumWithSubalbumsStaysInSubtree(): void
	{
		$response = $this->addAlbum($this->admin, $this->album4->id, true);

		$this->assertCreated($response);
		$this->assertItemsAreExactly($response, [$this->photo4->id, $this->subPhoto4->id]);
	}

	/**
	 * Require a password to access album4.
	 */
	private function lockAlbum4(): void
	{
		$this->perm4->password = Hash::make('password');
		$this->perm4->save();
	}

	/**
	 * Open a basket as $user (guest if null) and add a photo to it.
	 */
	private function addPhoto(?User $user, string $photo_id, string $album_id): TestResponse
	{
		return $this->asUser($user)->withCookie('basket_id', $this->openBasket($user))->postJson('Shop/Basket/Photo', [
			'photo_id' => $photo_id,
			'album_id' => $album_id,
			'size_variant' => PurchasableSizeVariantType::MEDIUM->value,
			'license_type' => PurchasableLicenseType::PERSONAL->value,
		]);
	}

	/**
	 * Open a basket as $user (guest if null) and add an album to it.
	 */
	private function addAlbum(?User $user, string $album_id, bool $include_subalbums): TestResponse
	{
		return $this->asUser($user)->withCookie('basket_id', $this->openBasket($user))->postJson('Shop/Basket/Album', [
			'album_id' => $album_id,
			'size_variant' => PurchasableSizeVariantType::MEDIUM->value,
			'license_type' => PurchasableLicenseType::PERSONAL->value,
			'include_subalbums' => $include_subalbums,
		]);
	}

	private function openBasket(?User $user): string
	{
		return $this->asUser($user)->getJson('Shop/Basket/')->getCookie('basket_id')->getValue();
	}

	private function asUser(?User $user): self
	{
		return $user === null ? $this : $this->actingAs($user);
	}

	/**
	 * @param string[] $photo_ids
	 */
	private function assertItemsAreExactly(TestResponse $response, array $photo_ids): void
	{
		$actual = collect($response->json('items'))->pluck('photo_id')->sort()->values()->all();
		sort($photo_ids);
		self::assertSame($photo_ids, $actual);
	}
}
