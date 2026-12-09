<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Shop;

use App\Constants\PhotoAlbum as PA;
use App\Constants\QueryLimits;
use App\DTO\PixelSizeAssignment;
use App\DTO\PrintSizeAssignment;
use App\DTO\PurchasableOption;
use App\DTO\PurchasableOptionCreate;
use App\Exceptions\Internal\LycheeLogicException;
use App\Models\Album;
use App\Models\Photo;
use App\Models\Purchasable;
use App\Models\PurchasablePixelSize;
use App\Models\PurchasablePrice;
use App\Models\PurchasablePrintSize;
use App\Services\RejectedPhotosScope;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class PurchasableService
{
	/**
	 * Determine if a photo is purchasable and get its pricing information.
	 *
	 * @param Photo  $photo    The photo to check
	 * @param string $album_id The album ID to consider for hierarchical pricing
	 *
	 * @return Purchasable|null The purchasable item or null if not available for purchase
	 */
	public function getEffectivePurchasableForPhoto(Photo $photo, string $album_id): ?Purchasable
	{
		// First check for photo-specific pricing
		$photo_specific_price = Purchasable::where('photo_id', $photo->id)
			->where('album_id', $album_id)
			->where('is_active', true)
			->first();

		if ($photo_specific_price !== null) {
			return $photo_specific_price;
		}

		return Purchasable::query()
			->select('purchasables.*')
			// This joins ensure that the album is also linked to the photo
			->join(PA::PHOTO_ALBUM, PA::ALBUM_ID, '=', 'purchasables.album_id')
			->where(PA::PHOTO_ID, $photo->id)
			->where('purchasables.album_id', $album_id)
			->where('purchasables.is_active', true)
			->whereNull('purchasables.photo_id')
			->first();
	}

	/**
	 * Check if a photo is purchasable and get its pricing options.
	 *
	 * @param Photo  $photo    The photo to check
	 * @param string $album_id The album ID to consider for hierarchical pricing
	 *
	 * @return PurchasableOption[] Array of available pricing options, empty if not purchasable
	 */
	public function getPhotoOptions(Photo $photo, string $album_id): array
	{
		/** @var ?Purchasable $pricing */
		$pricing = $this->getEffectivePurchasableForPhoto($photo, $album_id);
		if ($pricing === null) {
			return [];
		}

		$options = [];

		/** @var PurchasablePrice $price */
		foreach ($pricing->prices as $price) {
			$options[] = new PurchasableOption(
				$price->size_variant,
				$price->license_type,
				$price->price_cents,
				$pricing->id,
			);
		}

		return $options;
	}

	/**
	 * Get all purchasable photos in an album.
	 *
	 * @param string $album_id The album ID to fetch purchasable photos from
	 *
	 * @return \Illuminate\Support\Collection<int,Photo> Collection of purchasable photos
	 */
	public function getPurchasablePhotosInAlbum(string $album_id)
	{
		$query = Photo::query()
			->join(PA::PHOTO_ALBUM, PA::PHOTO_ID, '=', 'photos.id')
			->where(PA::ALBUM_ID, $album_id);
		// Feature 129, FR-129-18: rejects hidden from this viewer are not added.
		resolve(RejectedPhotosScope::class)->apply($query, Auth::user());

		return $query
			->where(function ($q) use ($album_id): void {
				$q->whereExists(function ($q2) use ($album_id): void {
					$q2->select(DB::raw(1))
						->from('purchasables')
						->whereNull('photo_id')
						->where('is_active', true)
						->where('album_id', $album_id);
				})->orWhereExists(function ($q3) use ($album_id): void {
					$q3->select(DB::raw(1))
						->from('purchasables')
						->whereColumn('purchasables.photo_id', 'photos.id')
						->where('is_active', true)
						->where('album_id', $album_id);
				});
			})
			->get();
	}

	/**
	 * Create a purchasable item for a photo.
	 *
	 * @param Photo                     $photo       The photo to make purchasable
	 * @param PurchasableOptionCreate[] $prices      Array PurchasableOptionCreate structures
	 * @param string|null               $description Public description
	 * @param string|null               $owner_notes Private notes for the owner
	 *
	 * @return Purchasable The created purchasable item
	 */
	public function createPurchasableForPhoto(
		Photo $photo,
		string $album_id,
		array $prices,
		?string $description = null,
		?string $owner_notes = null,
	): Purchasable {
		// Ensure the photo actually belongs to the target album
		if (
			DB::table(PA::PHOTO_ALBUM)
			->where(PA::PHOTO_ID, $photo->id)
			->where(PA::ALBUM_ID, $album_id)
			->exists() === false
		) {
			throw new LycheeLogicException('Photo does not belong to the given album_id');
		}

		return DB::transaction(function () use ($photo, $album_id, $prices, $description, $owner_notes): Purchasable {
			// Remove any existing purchasable for this photo to avoid duplicates
			DB::table('purchasable_prices')->where('purchasable_id', function ($query) use ($photo, $album_id): void {
				$query->select('id')->from('purchasables')->where('photo_id', $photo->id)->where('album_id', $album_id);
			})->delete();
			DB::table('purchasables')->where('photo_id', $photo->id)->where('album_id', $album_id)->delete();

			$purchasable = Purchasable::create([
				'photo_id' => $photo->id,
				'album_id' => $album_id,
				'description' => $description,
				'owner_notes' => $owner_notes,
				'is_active' => true,
			]);

			$this->updatePrices($purchasable, $prices);

			return $purchasable;
		});
	}

	/**
	 * Create a purchasable item for an album.
	 *
	 * @param Album                     $album                The album to make purchasable
	 * @param PurchasableOptionCreate[] $prices               Array of PurchasableOptionCreate structures
	 * @param bool                      $applies_to_subalbums Whether pricing applies to sub-albums
	 * @param string|null               $description          Public description
	 * @param string|null               $owner_notes          Private notes for the owner
	 *
	 * @return Purchasable The created purchasable item
	 */
	public function createPurchasableForAlbum(
		Album $album,
		array $prices,
		bool $applies_to_subalbums = false,
		?string $description = null,
		?string $owner_notes = null,
	): Purchasable {
		return DB::transaction(function () use ($album, $prices, $applies_to_subalbums, $description, $owner_notes): Purchasable {
			// Remove any existing purchasable for this album to avoid duplicates
			if ($applies_to_subalbums) {
				$album_ids = DB::table('albums')->select('id')->where('_lft', '>=', $album->_lft)
					->where('_rgt', '<=', $album->_rgt)
					->pluck('id')
					->toArray();
			} else {
				$album_ids = [$album->id];
			}

			// Clean the existing purchasables and their prices
			DB::table('purchasable_prices')->whereIn('purchasable_id', function ($query) use ($album_ids): void {
				$query->select('id')->from('purchasables')->whereNull('photo_id')->whereIn('album_id', $album_ids);
			})->delete();
			DB::table('purchasables')->whereNull('photo_id')->whereIn('album_id', $album_ids)->delete();

			$purchasable = [];
			foreach ($album_ids as $aid) {
				$purchasable[] = [
					'album_id' => $aid,
					'photo_id' => null,
					'description' => $description,
					'owner_notes' => $owner_notes,
					'is_active' => true,
				];
			}
			DB::table('purchasables')->insert($purchasable);

			// clear memory.
			unset($purchasable);

			$purchasables = Purchasable::query()->whereNull('photo_id')->whereIn('album_id', $album_ids)->get();

			foreach ($purchasables as $purchasable) {
				$this->updatePrices($purchasable, $prices);
			}

			return Purchasable::whereNull('photo_id')->where('album_id', $album->id)->first();
		});
	}

	/**
	 * Update prices for a purchasable item.
	 *
	 * @param Purchasable               $purchasable The purchasable item to update
	 * @param PurchasableOptionCreate[] $prices      Array of PurchasableOptionCreate structures
	 *
	 * @return Purchasable The updated purchasable item
	 */
	public function updatePrices(Purchasable $purchasable, array $prices): Purchasable
	{
		// Clear existing prices
		$purchasable->prices()->delete();

		foreach ($prices as $price) {
			$purchasable->setPriceFor($price->size_variant, $price->license_type, $price->price);
		}

		return $purchasable;
	}

	/**
	 * Delete a purchasable item.
	 *
	 * @param Purchasable $purchasable The purchasable to delete
	 *
	 * @return bool True if deletion was successful
	 */
	public function deletePurchasable(Purchasable $purchasable): bool
	{
		// Delete all prices first
		$purchasable->prices()->delete();

		// Then delete the purchasable itself
		return $purchasable->delete();
	}

	/**
	 * Delete multiple purchasable photos.
	 *
	 * @param string[] $photo_ids
	 * @param string[] $album_ids
	 *
	 * @return void
	 */
	public function deleteMulitplePhotoPurchasables(array $photo_ids, array $album_ids): void
	{
		// At most one chunk of each list per query (FR-112-09).
		foreach (array_chunk(array_values(array_unique($photo_ids)), QueryLimits::ID_CHUNK_SIZE) as $photo_chunk) {
			foreach (array_chunk(array_values(array_unique($album_ids)), QueryLimits::ID_CHUNK_SIZE) as $album_chunk) {
				PurchasablePrice::query()->whereIn('purchasable_id', function ($query) use ($photo_chunk, $album_chunk): void {
					$query->select('id')->from('purchasables')
						->whereIn('photo_id', $photo_chunk)
						->whereIn('album_id', $album_chunk);
				})->delete();

				Purchasable::query()
					->whereIn('photo_id', $photo_chunk)
					->whereIn('album_id', $album_chunk)
					->delete();
			}
		}
	}

	/**
	 * Delete multiple purchasable albums.
	 *
	 * @param string[] $album_ids
	 *
	 * @return void
	 */
	public function deleteMultipleAlbumPurchasables(array $album_ids): void
	{
		// At most one chunk of ids per query (FR-112-09).
		foreach (array_chunk(array_values(array_unique($album_ids)), QueryLimits::ID_CHUNK_SIZE) as $album_chunk) {
			PurchasablePrice::query()->whereIn('purchasable_id', function ($query) use ($album_chunk): void {
				$query->select('id')->from('purchasables')
					->whereIn('album_id', $album_chunk);
			})->delete();

			Purchasable::query()
				->whereIn('album_id', $album_chunk)
				->delete();
		}
	}

	/**
	 * Sync print size assignments for a purchasable item.
	 *
	 * Replaces all existing print size assignments with the provided list.
	 *
	 * @param Purchasable           $purchasable            The purchasable item to update
	 * @param PrintSizeAssignment[] $print_size_assignments Array of print size assignments
	 *
	 * @return Purchasable The updated purchasable item
	 */
	public function syncPrintSizes(Purchasable $purchasable, array $print_size_assignments): Purchasable
	{
		return DB::transaction(function () use ($purchasable, $print_size_assignments): Purchasable {
			$purchasable->printSizes()->delete();

			foreach ($print_size_assignments as $assignment) {
				PurchasablePrintSize::create([
					'purchasable_id' => $purchasable->id,
					'print_size_id' => $assignment->print_size_id,
					'price_cents' => $assignment->price,
				]);
			}

			return $purchasable;
		});
	}

	/**
	 * Sync pixel size assignments for a purchasable item.
	 *
	 * Replaces all existing pixel size assignments with the provided list.
	 *
	 * @param Purchasable           $purchasable            The purchasable item to update
	 * @param PixelSizeAssignment[] $pixel_size_assignments Array of pixel size assignments
	 *
	 * @return Purchasable The updated purchasable item
	 */
	public function syncPixelSizes(Purchasable $purchasable, array $pixel_size_assignments): Purchasable
	{
		return DB::transaction(function () use ($purchasable, $pixel_size_assignments): Purchasable {
			$purchasable->pixelSizes()->delete();

			foreach ($pixel_size_assignments as $assignment) {
				PurchasablePixelSize::create([
					'purchasable_id' => $purchasable->id,
					'pixel_size_id' => $assignment->pixel_size_id,
					'price_cents' => $assignment->price,
					'license_type' => $assignment->license_type,
				]);
			}

			return $purchasable;
		});
	}
}
