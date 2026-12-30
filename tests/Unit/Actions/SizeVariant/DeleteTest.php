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

namespace Tests\Unit\Actions\SizeVariant;

use App\Actions\SizeVariant\Delete;
use App\Actions\SizeVariant\UnnamedPaths;
use App\Enum\SizeVariantType;
use App\Enum\StorageDiskType;
use App\Jobs\FileDeleterJob;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Photo;
use App\Models\SizeVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\AbstractTestCase;

class DeleteTest extends AbstractTestCase
{
	use DatabaseTransactions;

	/**
	 * Test basic size variant deletion when not referenced in orders.
	 *
	 * Setup:
	 * - Photo with multiple size variants
	 * - None of the size variants are in orders
	 *
	 * When deleting size variants:
	 * - All specified size variants should be deleted
	 *
	 * @return void
	 */
	public function testDeleteSizeVariantsNotInOrders(): void
	{
		// Create a user for ownership
		$user = User::factory()->create();

		// Create photo with size variants
		$photo = Photo::factory()->owned_by($user)->create();

		// Get the size variants (created by factory)
		$size_variants = SizeVariant::where('photo_id', $photo->id)->get();
		$this->assertGreaterThan(0, $size_variants->count(), 'Photo should have size variants');

		$size_variant_ids = $size_variants->pluck('id')->all();

		// Verify initial state
		foreach ($size_variant_ids as $sv_id) {
			$this->assertDatabaseHas('size_variants', ['id' => $sv_id]);
		}

		// Execute deletion
		$delete_action = new Delete();
		$delete_action->do($size_variant_ids);

		// Verify all size variants are deleted
		foreach ($size_variant_ids as $sv_id) {
			$this->assertDatabaseMissing('size_variants', ['id' => $sv_id]);
		}
	}

	/**
	 * Test that size variants referenced in orders are preserved.
	 *
	 * Setup:
	 * - Photo with multiple size variants
	 * - One size variant has been purchased (order_item references it)
	 *
	 * When deleting all size variants:
	 * - Size variant referenced by order_item should still exist
	 * - Other size variants should be deleted
	 *
	 * @return void
	 */
	public function testDeleteSizeVariantsPreservesOrderReferences(): void
	{
		// Create a user for ownership
		$user = User::factory()->create();

		// Create photo with size variants
		$photo = Photo::factory()->owned_by($user)->create();

		// Get the size variants (created by factory)
		$size_variants = SizeVariant::where('photo_id', $photo->id)->get();
		$this->assertGreaterThan(0, $size_variants->count(), 'Photo should have size variants');

		// Pick one size variant to be "purchased"
		$purchased_size_variant = $size_variants->first();

		// Create an order with an item referencing this size variant
		$order = Order::factory()->create(['user_id' => $user->id]);
		OrderItem::factory()->create([
			'order_id' => $order->id,
			'photo_id' => $photo->id,
			'size_variant_id' => $purchased_size_variant->id,
			'title' => $photo->title,
		]);

		$size_variant_ids = $size_variants->pluck('id')->all();

		// Verify initial state
		$this->assertDatabaseHas('size_variants', ['id' => $purchased_size_variant->id]);
		$this->assertDatabaseHas('order_items', ['size_variant_id' => $purchased_size_variant->id]);

		// Execute deletion of all size variants
		$delete_action = new Delete();
		$delete_action->do($size_variant_ids);

		// Verify the purchased size variant still exists
		$this->assertDatabaseHas('size_variants', ['id' => $purchased_size_variant->id]);

		// Verify the order item still references the size variant
		$this->assertDatabaseHas('order_items', ['size_variant_id' => $purchased_size_variant->id]);

		// Verify other size variants are deleted
		$other_size_variant_ids = $size_variants->pluck('id')->reject(fn ($id): bool => $id === $purchased_size_variant->id);
		foreach ($other_size_variant_ids as $sv_id) {
			$this->assertDatabaseMissing('size_variants', ['id' => $sv_id]);
		}
	}

	/**
	 * Test that multiple size variants in different orders are preserved.
	 *
	 * Setup:
	 * - Photo with multiple size variants
	 * - Two different size variants have been purchased in different orders
	 *
	 * When deleting all size variants:
	 * - Both size variants referenced by orders should still exist
	 * - Other size variants should be deleted
	 *
	 * @return void
	 */
	public function testDeleteSizeVariantsPreservesMultipleOrderReferences(): void
	{
		// Create a user for ownership
		$user = User::factory()->create();

		// Create photo with size variants
		$photo = Photo::factory()->owned_by($user)->create();

		// Get the size variants
		$size_variants = SizeVariant::where('photo_id', $photo->id)->get();
		$this->assertGreaterThanOrEqual(2, $size_variants->count(), 'Photo should have at least 2 size variants');

		// Pick two size variants to be "purchased"
		$purchased_sv_1 = $size_variants->first();
		$purchased_sv_2 = $size_variants->skip(1)->first();

		// Create orders with items referencing these size variants
		$order1 = Order::factory()->create(['user_id' => $user->id]);
		OrderItem::factory()->create([
			'order_id' => $order1->id,
			'photo_id' => $photo->id,
			'size_variant_id' => $purchased_sv_1->id,
			'title' => $photo->title,
		]);

		$order2 = Order::factory()->create(['user_id' => $user->id]);
		OrderItem::factory()->create([
			'order_id' => $order2->id,
			'photo_id' => $photo->id,
			'size_variant_id' => $purchased_sv_2->id,
			'title' => $photo->title,
		]);

		$size_variant_ids = $size_variants->pluck('id')->all();

		// Execute deletion of all size variants
		$delete_action = new Delete();
		$delete_action->do($size_variant_ids);

		// Verify both purchased size variants still exist
		$this->assertDatabaseHas('size_variants', ['id' => $purchased_sv_1->id]);
		$this->assertDatabaseHas('size_variants', ['id' => $purchased_sv_2->id]);

		// Verify order items still reference the size variants
		$this->assertDatabaseHas('order_items', ['size_variant_id' => $purchased_sv_1->id]);
		$this->assertDatabaseHas('order_items', ['size_variant_id' => $purchased_sv_2->id]);

		// Verify other size variants are deleted
		$other_size_variant_ids = $size_variants->pluck('id')
			->reject(fn ($id): bool => $id === $purchased_sv_1->id || $id === $purchased_sv_2->id);
		foreach ($other_size_variant_ids as $sv_id) {
			$this->assertDatabaseMissing('size_variants', ['id' => $sv_id]);
		}
	}

	/**
	 * Test deleting size variants with mixed order references.
	 *
	 * Setup:
	 * - Two photos each with size variants
	 * - Photo A has one size variant in an order
	 * - Photo B has no size variants in orders
	 *
	 * When deleting all size variants from both photos:
	 * - Photo A's purchased size variant should be preserved
	 * - Photo A's other size variants should be deleted
	 * - All of Photo B's size variants should be deleted
	 *
	 * @return void
	 */
	public function testDeleteMixedSizeVariantsWithOrderReferences(): void
	{
		// Create a user for ownership
		$user = User::factory()->create();

		// Create two photos with size variants
		$photo_a = Photo::factory()->owned_by($user)->create();
		$photo_b = Photo::factory()->owned_by($user)->create();

		// Get size variants for both photos
		$size_variants_a = SizeVariant::where('photo_id', $photo_a->id)->get();
		$size_variants_b = SizeVariant::where('photo_id', $photo_b->id)->get();

		$this->assertGreaterThan(0, $size_variants_a->count(), 'Photo A should have size variants');
		$this->assertGreaterThan(0, $size_variants_b->count(), 'Photo B should have size variants');

		// Pick one size variant from photo A to be "purchased"
		$purchased_size_variant = $size_variants_a->first();

		// Create an order with an item referencing photo A's size variant
		$order = Order::factory()->create(['user_id' => $user->id]);
		OrderItem::factory()->create([
			'order_id' => $order->id,
			'photo_id' => $photo_a->id,
			'size_variant_id' => $purchased_size_variant->id,
			'title' => $photo_a->title,
		]);

		// Collect all size variant IDs from both photos
		$all_size_variant_ids = $size_variants_a->pluck('id')
			->merge($size_variants_b->pluck('id'))
			->all();

		// Execute deletion of all size variants
		$delete_action = new Delete();
		$delete_action->do($all_size_variant_ids);

		// Verify photo A's purchased size variant still exists
		$this->assertDatabaseHas('size_variants', ['id' => $purchased_size_variant->id]);

		// Verify other size variants from photo A are deleted
		$other_size_variant_ids_a = $size_variants_a->pluck('id')
			->reject(fn ($id): bool => $id === $purchased_size_variant->id);
		foreach ($other_size_variant_ids_a as $sv_id) {
			$this->assertDatabaseMissing('size_variants', ['id' => $sv_id]);
		}

		// Verify all size variants from photo B are deleted
		foreach ($size_variants_b->pluck('id') as $sv_id) {
			$this->assertDatabaseMissing('size_variants', ['id' => $sv_id]);
		}
	}

	/**
	 * S-112-15: with an order item delivered by URL (NULL size_variant_id)
	 * present, unsold variants lose rows and files; the sold variant keeps its
	 * row and file and is detached from its photo.
	 *
	 * @return void
	 */
	public function testDeleteWithUrlDeliveredOrderItemDetachesOnlySoldVariant(): void
	{
		Bus::fake();
		$user = User::factory()->create();
		$photo = Photo::factory()->owned_by($user)->create();
		$size_variants = SizeVariant::where('photo_id', $photo->id)->get();
		self::assertGreaterThanOrEqual(2, $size_variants->count());
		$sold = $size_variants->first();
		$unsold = $size_variants->reject(fn (SizeVariant $sv): bool => $sv->id === $sold->id);

		$order = Order::factory()->create(['user_id' => $user->id]);
		OrderItem::factory()->create([
			'order_id' => $order->id,
			'photo_id' => $photo->id,
			'size_variant_id' => $sold->id,
			'title' => $photo->title,
		]);
		OrderItem::factory()->create([
			'order_id' => $order->id,
			'photo_id' => $photo->id,
			'size_variant_id' => null,
			'download_link' => 'https://example.com/print.zip',
			'title' => $photo->title,
		]);

		new Delete()->do($size_variants->pluck('id')->all());

		$this->assertDatabaseHas('size_variants', ['id' => $sold->id, 'photo_id' => null]);
		$queued = Bus::dispatched(FileDeleterJob::class)
			->concat(Bus::dispatchedAfterResponse(FileDeleterJob::class))
			->flatMap(fn (FileDeleterJob $job): array => $job->file_list)
			->all();
		self::assertNotContains($sold->short_path, $queued);
		foreach ($unsold as $sv) {
			$this->assertDatabaseMissing('size_variants', ['id' => $sv->id]);
			self::assertContains($sv->short_path, $queued);
		}
	}

	/**
	 * Feature 136, S-136-16 (FR-136-09, Q-136-07 A): the file jobs carry
	 * every path; when they run, a file another photo's row still names, as
	 * its file or as its watermarked copy, stays and the others go.
	 */
	public function testAFileAnotherPhotosRowNamesIsKept(): void
	{
		Bus::fake();
		Storage::fake(StorageDiskType::LOCAL->value);
		$user = User::factory()->create();
		$deleted = Photo::factory()->owned_by($user)->create();
		$other = Photo::factory()->owned_by($user)->create();
		$original = $this->variantOf($deleted, SizeVariantType::ORIGINAL);
		$medium = $this->variantOf($deleted, SizeVariantType::MEDIUM);
		$thumb = $this->variantOf($deleted, SizeVariantType::THUMB);
		DB::table('size_variants')->where('id', '=', $medium->id)->update(['short_path_watermarked' => 'medium/wm/shared.jpg']);
		DB::table('size_variants')->where('id', '=', $this->variantOf($other, SizeVariantType::ORIGINAL)->id)->update(['short_path' => $original->short_path]);
		DB::table('size_variants')->where('id', '=', $this->variantOf($other, SizeVariantType::MEDIUM)->id)->update(['short_path_watermarked' => 'medium/wm/shared.jpg']);
		$files = [$original->short_path, 'medium/wm/shared.jpg', $medium->short_path, $thumb->short_path];
		foreach ($files as $file) {
			Storage::disk(StorageDiskType::LOCAL->value)->put($file, 'data');
		}

		new Delete()->do(SizeVariant::query()->where('photo_id', '=', $deleted->id)->pluck('id')->all());

		self::assertSame([], array_values(array_diff($files, $this->queuedPaths())), 'the jobs carry every path');
		$this->runQueuedJobs();
		Storage::disk(StorageDiskType::LOCAL->value)->assertExists([$original->short_path, 'medium/wm/shared.jpg']);
		Storage::disk(StorageDiskType::LOCAL->value)->assertMissing([$medium->short_path, $thumb->short_path]);
	}

	/** Feature 136, S-136-16 (FR-136-09): two rows naming one file and deleted together leave nothing that keeps it. */
	public function testTwoRowsNamingOneFileDeletedTogetherDeleteIt(): void
	{
		Bus::fake();
		Storage::fake(StorageDiskType::LOCAL->value);
		[$first, $second] = $this->twoRowsNamingOneFile();

		new Delete()->do([$first->id, $second->id]);

		$this->runQueuedJobs();
		Storage::disk(StorageDiskType::LOCAL->value)->assertMissing($first->short_path);
	}

	/**
	 * Feature 136, S-136-20 (FR-136-09, Q-136-07 A): two deletes, each while
	 * the other row still exists, as two transactions at the same time see
	 * it. Both jobs carry the path; run after both deletes, they delete it.
	 */
	public function testTwoDeletesEachWhileTheOtherRowExistsDeleteTheFile(): void
	{
		Bus::fake();
		Storage::fake(StorageDiskType::LOCAL->value);
		[$first, $second] = $this->twoRowsNamingOneFile();

		new Delete()->do([$first->id]);
		self::assertContains($first->short_path, $this->queuedPaths(), 'queued although the other row still names it');
		new Delete()->do([$second->id]);

		$this->runQueuedJobs();
		Storage::disk(StorageDiskType::LOCAL->value)->assertMissing($first->short_path);
	}

	/**
	 * Two ORIGINAL rows of two photos naming one file on the local disk, the file on the disk.
	 *
	 * @return array{0:SizeVariant,1:SizeVariant}
	 */
	private function twoRowsNamingOneFile(): array
	{
		$user = User::factory()->create();
		$first = $this->variantOf(Photo::factory()->owned_by($user)->create(), SizeVariantType::ORIGINAL);
		$second = $this->variantOf(Photo::factory()->owned_by($user)->create(), SizeVariantType::ORIGINAL);
		DB::table('size_variants')->where('id', '=', $second->id)->update(['short_path' => $first->short_path]);
		Storage::disk(StorageDiskType::LOCAL->value)->put($first->short_path, 'data');

		return [$first, $second];
	}

	/** Runs every FileDeleterJob dispatched, as the queue would after the response. */
	private function runQueuedJobs(): void
	{
		Bus::dispatched(FileDeleterJob::class)
			->concat(Bus::dispatchedAfterResponse(FileDeleterJob::class))
			->each(fn (FileDeleterJob $job) => $job->handle(new UnnamedPaths()));
	}

	private function variantOf(Photo $photo, SizeVariantType $type): SizeVariant
	{
		return SizeVariant::query()->where('photo_id', '=', $photo->id)->where('type', '=', $type)->firstOrFail();
	}

	/**
	 * Paths of every FileDeleterJob dispatched (inline or after the response).
	 *
	 * @return string[]
	 */
	private function queuedPaths(): array
	{
		return Bus::dispatched(FileDeleterJob::class)
			->concat(Bus::dispatchedAfterResponse(FileDeleterJob::class))
			->flatMap(fn (FileDeleterJob $job): array => $job->file_list)
			->all();
	}
}
