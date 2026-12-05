<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

/**
 * @noinspection PhpDocMissingThrowsInspection
 * @noinspection PhpUnhandledExceptionInspection
 */

namespace Tests\Unit\Actions\Photo;

use App\Actions\Photo\ResizeOriginal\Eligibility;
use App\Actions\Photo\ResizeOriginal\ResizeSettings;
use App\Enum\ResizeSkipReason;
use App\Image\ResizableFormats;
use App\Models\Album;
use App\Models\Configs;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Photo;
use App\Models\Purchasable;
use App\Models\User;
use App\Repositories\ConfigManager;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Config;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\AbstractTestCase;
use Tests\Traits\RequireSE;

/**
 * Feature 126: which originals may be resized (FR-126-02, Q-126-05 A, S-126-07)
 * and when the feature is active (FR-126-12, FR-126-14, S-126-17, S-126-21).
 */
class ResizeEligibilityTest extends AbstractTestCase
{
	use DatabaseTransactions;
	use RequireSE;

	protected function setUp(): void
	{
		parent::setUp();
		Config::set('features.v8', true);
		Configs::set('auto_resize_original_enabled', true);
		Configs::set('auto_resize_original_existing_enabled', true);
		Configs::set('auto_resize_original_max_long_edge', 3840);
		Configs::set('auto_resize_original_max_short_edge', 2160);
		Configs::set('auto_resize_original_update_checksum', false);
		$this->requireSe();
	}

	protected function tearDown(): void
	{
		// Config values are not rolled back by DatabaseTransactions on this suite.
		Configs::set('auto_resize_original_enabled', false);
		Configs::set('auto_resize_original_existing_enabled', false);
		Configs::set('auto_resize_original_max_long_edge', 3840);
		Configs::set('auto_resize_original_max_short_edge', 2160);
		Configs::set('auto_resize_original_update_checksum', false);
		Configs::set('imagick', true);
		$this->resetSe();
		parent::tearDown();
	}

	private function photo(string $mime_type, bool $is_360 = false): Photo
	{
		$photo = Photo::factory()->owned_by(User::factory()->create())->create(['mime_type' => $mime_type]);
		$photo->is_360 = $is_360;
		$photo->save();

		return $photo->refresh();
	}

	/**
	 * @return array<string,array{string,bool,?ResizeSkipReason}>
	 */
	public static function eligibilityProvider(): array
	{
		return [
			'jpeg' => ['image/jpeg', false, null],
			'png' => ['image/png', false, null],
			'webp' => ['image/webp', false, null],
			'gif' => ['image/gif', false, ResizeSkipReason::GIF],
			'video' => ['video/mp4', false, ResizeSkipReason::VIDEO],
			'pdf' => ['application/pdf', false, ResizeSkipReason::RAW],
			'raw' => ['image/x-canon-cr2', false, ResizeSkipReason::RAW],
			'360 photo' => ['image/jpeg', true, ResizeSkipReason::PANORAMA_360],
		];
	}

	#[DataProvider('eligibilityProvider')]
	public function testEligibility(string $mime_type, bool $is_360, ?ResizeSkipReason $expected): void
	{
		self::assertSame($expected, resolve(Eligibility::class)->check($this->photo($mime_type, $is_360)));
	}

	public function testMissingOriginal(): void
	{
		$photo = $this->photo('image/jpeg');
		$photo->size_variants->getOriginal()->delete();
		$photo->refresh();

		self::assertSame(ResizeSkipReason::NO_ORIGINAL, resolve(Eligibility::class)->check($photo));
	}

	public function testSoldOriginal(): void
	{
		$photo = $this->photo('image/jpeg');
		$order = Order::factory()->create(['user_id' => User::factory()->create()->id]);
		OrderItem::factory()->create([
			'order_id' => $order->id,
			'photo_id' => $photo->id,
			'size_variant_id' => $photo->size_variants->getOriginal()->id,
			'title' => 'sold',
		]);

		self::assertSame(ResizeSkipReason::SOLD, resolve(Eligibility::class)->check($photo));
	}

	/**
	 * @return array<string,array{string,?ResizeSkipReason}>
	 */
	public static function shopOfferProvider(): array
	{
		return [
			'offer on an album that contains the photo' => ['album', ResizeSkipReason::PURCHASABLE],
			'offer on the photo itself' => ['photo', ResizeSkipReason::PURCHASABLE],
			'inactive offer' => ['inactive', ResizeSkipReason::PURCHASABLE],
			'offer on another album' => ['other album', null],
			'offer on another photo of the album' => ['other photo', null],
		];
	}

	/**
	 * Q-126-15 A, S-126-28: a photo offered in the shop is never resized.
	 */
	#[DataProvider('shopOfferProvider')]
	public function testShopOffer(string $offer, ?ResizeSkipReason $expected): void
	{
		$owner = User::factory()->create();
		$album = Album::factory()->as_root()->owned_by($owner)->create();
		$other_album = Album::factory()->as_root()->owned_by($owner)->create();
		$photo = Photo::factory()->owned_by($owner)->in($album)->create(['mime_type' => 'image/jpeg']);
		$other_photo = Photo::factory()->owned_by($owner)->in($album)->create(['mime_type' => 'image/jpeg']);
		$purchasable = match ($offer) {
			'album' => Purchasable::factory()->forAlbum($album->id),
			'photo' => Purchasable::factory()->forPhoto($photo->id, $album->id),
			'inactive' => Purchasable::factory()->forAlbum($album->id)->inactive(),
			'other album' => Purchasable::factory()->forAlbum($other_album->id),
			'other photo' => Purchasable::factory()->forPhoto($other_photo->id, $album->id),
		};
		$purchasable->create();

		self::assertSame($expected, resolve(Eligibility::class)->check($photo->refresh()));
	}

	public function testFormatsWithoutImagick(): void
	{
		Configs::set('imagick', false);
		$formats = resolve(ResizableFormats::class)->mimeTypes();

		self::assertEqualsCanonicalizing(['image/jpeg', 'image/png', 'image/webp'], $formats);
		self::assertSame(ResizeSkipReason::UNSUPPORTED_FORMAT, resolve(Eligibility::class)->check($this->photo('image/avif')));
	}

	public function testFormatsWithImagickFollowItsCoders(): void
	{
		if (!extension_loaded('imagick')) {
			self::markTestSkipped('Imagick is not available.');
		}
		Configs::set('imagick', true);
		$formats = resolve(ResizableFormats::class)->mimeTypes();

		self::assertContains('image/jpeg', $formats);
		self::assertSame(\Imagick::queryFormats('AVIF') !== [], in_array('image/avif', $formats, true));
		self::assertSame(\Imagick::queryFormats('HEIC') !== [], in_array('image/heic', $formats, true));
		self::assertSame(\Imagick::queryFormats('JXL') !== [], in_array('image/jxl', $formats, true));
		self::assertNotContains('image/gif', $formats);
	}

	public function testSettingsActive(): void
	{
		$settings = ResizeSettings::fromConfig(resolve(ConfigManager::class));

		self::assertTrue($settings->isActive());
		self::assertTrue($settings->existingAllowed());
		self::assertSame(3840, $settings->max_long_edge);
		self::assertSame(2160, $settings->max_short_edge);
		self::assertFalse($settings->update_checksum);
	}

	/**
	 * @return array<string,array{string}>
	 */
	public static function inactiveProvider(): array
	{
		return [
			'setting off' => ['setting'],
			'no licence' => ['licence'],
			'v8 off' => ['v8'],
			'both limits zero' => ['limits'],
		];
	}

	#[DataProvider('inactiveProvider')]
	public function testSettingsInactive(string $case): void
	{
		match ($case) {
			'setting' => Configs::set('auto_resize_original_enabled', false),
			'licence' => $this->resetSe(),
			'v8' => Config::set('features.v8', false),
			'limits' => [Configs::set('auto_resize_original_max_long_edge', 0), Configs::set('auto_resize_original_max_short_edge', 0)],
		};
		$settings = ResizeSettings::fromConfig(resolve(ConfigManager::class));

		self::assertFalse($settings->isActive());
		self::assertFalse($settings->existingAllowed());
	}

	public function testExistingNeedsItsOwnSetting(): void
	{
		Configs::set('auto_resize_original_existing_enabled', false);
		$settings = ResizeSettings::fromConfig(resolve(ConfigManager::class));

		self::assertTrue($settings->isActive());
		self::assertFalse($settings->existingAllowed());
	}
}
