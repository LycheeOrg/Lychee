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

namespace Tests\Feature_v2\Maintenance;

use App\Actions\Photo\ResizeOriginal\ResizeSkips;
use App\Enum\SizeVariantType;
use App\Jobs\ResizeOriginalJob;
use App\Models\Configs;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Photo;
use App\Models\Purchasable;
use App\Models\SizeVariant;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature_v2\Base\BaseApiWithDataTest;
use Tests\Traits\RequireSE;

/**
 * Feature 126 (FR-126-08, FR-126-12, FR-126-14; S-126-11, S-126-12, S-126-17, S-126-21, S-126-25, S-126-26):
 * the Maintenance task counts and queues the existing originals above the limits.
 * Fixture originals are 4320 × 2880, below the 7000 px limit used here.
 */
class ResizeOriginalsTest extends BaseApiWithDataTest
{
	use RequireSE;

	protected function setUp(): void
	{
		parent::setUp();
		// Before any request: the request scopes the licence it resolves.
		$this->requireSe();
		Config::set('features.v8', true);
		Configs::set('auto_resize_original_enabled', true);
		Configs::set('auto_resize_original_existing_enabled', true);
		Configs::set('auto_resize_original_max_long_edge', 7000);
		Configs::set('auto_resize_original_max_short_edge', 0);
	}

	protected function tearDown(): void
	{
		Configs::set('auto_resize_original_enabled', false);
		Configs::set('auto_resize_original_existing_enabled', false);
		Configs::set('auto_resize_original_max_long_edge', 3840);
		Configs::set('auto_resize_original_max_short_edge', 2160);
		Configs::set('maintenance_processing_limit', 5000);
		$this->resetSe();
		parent::tearDown();
	}

	private function photo(string $mime_type, int $width, int $height, bool $is_360 = false): Photo
	{
		$photo = Photo::factory()->owned_by($this->admin)->create(['mime_type' => $mime_type]);
		$photo->is_360 = $is_360;
		$photo->save();
		SizeVariant::query()
			->where('photo_id', '=', $photo->id)
			->where('type', '=', SizeVariantType::ORIGINAL->value)
			->update(['width' => $width, 'height' => $height]);

		return $photo;
	}

	private static function recordSkip(Photo $photo): void
	{
		DB::table(ResizeSkips::TABLE)->insert(['photo_id' => $photo->id, 'reason' => 'symlink', 'created_at' => now()]);
	}

	private function oversizedCount(): int
	{
		$response = $this->actingAs($this->admin)->getJsonWithData('Maintenance::resizeOriginals');
		$this->assertOk($response);

		return (int) $response->getContent();
	}

	public function testGuest(): void
	{
		$this->assertUnauthorized($this->getJsonWithData('Maintenance::resizeOriginals'));
		$this->assertUnauthorized($this->postJson('Maintenance::resizeOriginals'));
	}

	public function testUser(): void
	{
		$this->assertForbidden($this->actingAs($this->userLocked)->getJsonWithData('Maintenance::resizeOriginals'));
		$this->assertForbidden($this->actingAs($this->userLocked)->postJson('Maintenance::resizeOriginals'));
	}

	public function testCountsEligibleOriginalsAboveTheLongLimit(): void
	{
		$this->photo('image/jpeg', 8000, 6000);
		$this->photo('image/png', 6000, 8000);
		$this->photo('image/jpeg', 6000, 4000);
		$this->photo('image/gif', 8000, 6000);
		$this->photo('image/jpeg', 8000, 4000, is_360: true);
		$this->photo('video/mp4', 8000, 6000);

		self::assertSame(2, $this->oversizedCount());
	}

	public function testCountsEligibleOriginalsAboveTheShortLimit(): void
	{
		Configs::set('auto_resize_original_max_long_edge', 0);
		Configs::set('auto_resize_original_max_short_edge', 5000);
		$this->photo('image/jpeg', 8000, 6000);
		$this->photo('image/jpeg', 4000, 8000);
		$this->photo('image/jpeg', 9000, 4000);

		self::assertSame(1, $this->oversizedCount());
	}

	public function testQueuesUpToTheProcessingLimit(): void
	{
		$this->photo('image/jpeg', 8000, 6000);
		$this->photo('image/jpeg', 8000, 6000);
		Configs::set('maintenance_processing_limit', 1);
		Bus::fake([ResizeOriginalJob::class]);

		$this->assertNoContent($this->actingAs($this->admin)->postJson('Maintenance::resizeOriginals'));

		Bus::assertDispatchedTimes(ResizeOriginalJob::class, 1);
		Bus::assertDispatched(ResizeOriginalJob::class, fn (ResizeOriginalJob $job): bool => $job->then_upload_to_s3 === false);
	}

	public function testRecordedOriginalsAreNotCounted(): void
	{
		$this->photo('image/jpeg', 8000, 6000);
		self::recordSkip($this->photo('image/jpeg', 8000, 6000));

		self::assertSame(1, $this->oversizedCount());
	}

	public function testSoldOriginalsAreLeftOut(): void
	{
		$photo = $this->photo('image/jpeg', 8000, 6000);
		$sold = $this->photo('image/jpeg', 8000, 6000);
		$order = Order::factory()->create(['user_id' => $this->userMayUpload2->id]);
		OrderItem::factory()->create([
			'order_id' => $order->id,
			'photo_id' => $sold->id,
			'size_variant_id' => $sold->size_variants->getOriginal()->id,
			'title' => 'sold',
		]);
		Bus::fake([ResizeOriginalJob::class]);

		self::assertSame(1, $this->oversizedCount());
		$this->assertNoContent($this->actingAs($this->admin)->postJson('Maintenance::resizeOriginals'));

		Bus::assertDispatchedTimes(ResizeOriginalJob::class, 1);
		Bus::assertDispatched(ResizeOriginalJob::class, fn (ResizeOriginalJob $job): bool => $job->uniqueId() === 'resize-original:' . $photo->id);
	}

	/**
	 * Q-126-15 A, S-126-28: photos offered in the shop, through one of their
	 * albums or on their own, are neither counted nor dispatched.
	 */
	public function testPhotosOfferedInTheShopAreLeftOut(): void
	{
		$photo = $this->photo('image/jpeg', 8000, 6000);
		$in_shop_album = $this->photo('image/jpeg', 8000, 6000);
		$in_shop_album->albums()->attach($this->album1->id);
		Purchasable::factory()->forAlbum($this->album1->id)->create();
		$offered_alone = $this->photo('image/jpeg', 8000, 6000);
		$offered_alone->albums()->attach($this->album2->id);
		Purchasable::factory()->forPhoto($offered_alone->id, $this->album2->id)->create();
		Bus::fake([ResizeOriginalJob::class]);

		self::assertSame(1, $this->oversizedCount());
		$this->assertNoContent($this->actingAs($this->admin)->postJson('Maintenance::resizeOriginals'));

		Bus::assertDispatchedTimes(ResizeOriginalJob::class, 1);
		Bus::assertDispatched(ResizeOriginalJob::class, fn (ResizeOriginalJob $job): bool => $job->uniqueId() === 'resize-original:' . $photo->id);
	}

	public function testBatchPassesOverRecordedOriginals(): void
	{
		Configs::set('maintenance_processing_limit', 1);
		$photos = [$this->photo('image/jpeg', 8000, 6000), $this->photo('image/jpeg', 8000, 6000)];
		// Batches go by photo id: record the one the batch would take first.
		usort($photos, fn (Photo $a, Photo $b): int => strcmp($a->id, $b->id));
		self::recordSkip($photos[0]);
		Bus::fake([ResizeOriginalJob::class]);

		$this->assertNoContent($this->actingAs($this->admin)->postJson('Maintenance::resizeOriginals'));

		Bus::assertDispatchedTimes(ResizeOriginalJob::class, 1);
		Bus::assertDispatched(ResizeOriginalJob::class, fn (ResizeOriginalJob $job): bool => $job->uniqueId() === 'resize-original:' . $photos[1]->id);
	}

	/**
	 * @return array<string,array{string}>
	 */
	public static function disabledProvider(): array
	{
		return [
			'auto-resize off' => ['enabled'],
			'existing photos off' => ['existing'],
			'v8 off' => ['v8'],
			'no licence' => ['licence'],
		];
	}

	#[DataProvider('disabledProvider')]
	public function testDisabled(string $case): void
	{
		$this->photo('image/jpeg', 8000, 6000);
		match ($case) {
			'enabled' => Configs::set('auto_resize_original_enabled', false),
			'existing' => Configs::set('auto_resize_original_existing_enabled', false),
			'v8' => Config::set('features.v8', false),
			'licence' => $this->resetSe(),
		};
		Bus::fake([ResizeOriginalJob::class]);

		self::assertSame(0, $this->oversizedCount());
		$this->assertNoContent($this->actingAs($this->admin)->postJson('Maintenance::resizeOriginals'));
		Bus::assertNotDispatched(ResizeOriginalJob::class);
	}
}
