<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace Database\Factories;

use App\Enum\PurchasableLicenseType;
use App\Enum\PurchasableSizeVariantType;
use App\Models\Album;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Photo;
use App\Models\Purchasable;
use App\Services\MoneyService;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\OrderItem>
 */
class OrderItemFactory extends Factory
{
	/**
	 * The name of the factory's corresponding model.
	 *
	 * @var class-string<OrderItem>
	 */
	protected $model = OrderItem::class;

	/**
	 * Define the model's default state.
	 *
	 * @return array<string,mixed>
	 */
	public function definition(): array
	{
		return [
			'order_id' => null,
			'purchasable_id' => null,
			'album_id' => null,
			'photo_id' => null,
			'title' => null,
			'license_type' => fake()->randomElement(PurchasableLicenseType::cases()),
			'price_cents' => resolve(MoneyService::class)->createFromCents(fake()->numberBetween(500, 5000)),
			'size_variant_type' => fake()->randomElement(PurchasableSizeVariantType::cases()),
			'item_notes' => fake()->optional()->sentence(),
		];
	}

	/**
	 * Create an order item for a specific order.
	 */
	public function forOrder(Order|int $order): self
	{
		$order_id = $order instanceof Order ? $order->id : $order;

		return $this->state(fn (array $attributes): array => [
			'order_id' => $order_id,
		]);
	}

	/**
	 * Create an order item for a specific purchasable.
	 */
	public function forPurchasable(Purchasable|int $purchasable): self
	{
		$purchasable_id = $purchasable instanceof Purchasable ? $purchasable->id : $purchasable;

		return $this->state(fn (array $attributes): array => [
			'purchasable_id' => $purchasable_id,
		]);
	}

	/**
	 * Create an order item for a photo.
	 */
	public function forPhoto(Photo|string|null $photo = null): self
	{
		$photo_title = fake()->words(2, true) . ' Photo';
		if (is_string($photo) || $photo === null) {
			$photo_id = $photo;
		} else {
			$photo_id = $photo->id;
			$photo_title = $photo->title ?? $photo_title;
		}

		return $this->state(fn (array $attributes): array => [
			'photo_id' => $photo_id,
			'title' => $photo_title,
		]);
	}

	/**
	 * Create an order item for an album.
	 */
	public function forAlbum(Album|string|null $album = null): self
	{
		$album_title = fake()->words(2, true) . ' Album';
		if (is_string($album) || $album === null) {
			$album_id = $album;
		} else {
			$album_id = $album->id;
			$album_title = $album->title;
		}

		return $this->state(fn (array $attributes): array => [
			'album_id' => $album_id,
			'title' => $album_title,
		]);
	}

	/**
	 * Create an order item with a specific license type.
	 */
	public function withLicenseType(PurchasableLicenseType $license_type): self
	{
		return $this->state(fn (array $attributes): array => [
			'license_type' => $license_type,
		]);
	}

	/**
	 * Create an order item with a specific size variant.
	 */
	public function withSizeVariant(PurchasableSizeVariantType $size_variant): self
	{
		return $this->state(fn (array $attributes): array => [
			'size_variant_type' => $size_variant,
		]);
	}

	/**
	 * Create an order item with personal license.
	 */
	public function personalLicense(): self
	{
		return $this->withLicenseType(PurchasableLicenseType::PERSONAL);
	}

	/**
	 * Create an order item with commercial license.
	 */
	public function commercialLicense(): self
	{
		return $this->withLicenseType(PurchasableLicenseType::COMMERCIAL);
	}

	/**
	 * Create an order item with extended license.
	 */
	public function extendedLicense(): self
	{
		return $this->withLicenseType(PurchasableLicenseType::EXTENDED);
	}

	/**
	 * Create an order item with medium size variant.
	 */
	public function mediumSize(): self
	{
		return $this->withSizeVariant(PurchasableSizeVariantType::MEDIUM);
	}

	/**
	 * Create an order item with medium2x size variant.
	 */
	public function medium2xSize(): self
	{
		return $this->withSizeVariant(PurchasableSizeVariantType::MEDIUM2x);
	}

	/**
	 * Create an order item with original size variant.
	 */
	public function originalSize(): self
	{
		return $this->withSizeVariant(PurchasableSizeVariantType::ORIGINAL);
	}

	/**
	 * Create an order item with full size variant.
	 */
	public function fullSize(): self
	{
		return $this->withSizeVariant(PurchasableSizeVariantType::FULL);
	}

	/**
	 * Create an order item with a specific price in cents.
	 */
	public function withPriceCents(int $cents): self
	{
		return $this->state(fn (array $attributes): array => [
			'price_cents' => resolve(MoneyService::class)->createFromCents($cents),
		]);
	}

	/**
	 * Create an order item with a specific price in dollars.
	 */
	public function withPriceDollars(float $dollars): self
	{
		return $this->withPriceCents((int) ($dollars * 100));
	}

	/**
	 * Create an order item with a specific title.
	 */
	public function withTitle(string $title): self
	{
		return $this->state(fn (array $attributes): array => [
			'title' => $title,
		]);
	}

	/**
	 * Create an order item with notes.
	 */
	public function withNotes(string|null $notes = null): self
	{
		return $this->state(fn (array $attributes): array => [
			'item_notes' => $notes ?? fake()->paragraph(),
		]);
	}
}