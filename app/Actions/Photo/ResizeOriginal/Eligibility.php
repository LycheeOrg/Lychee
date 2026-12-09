<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Photo\ResizeOriginal;

use App\Constants\PhotoAlbum as PA;
use App\Enum\ResizeSkipReason;
use App\Image\ResizableFormats;
use App\Models\Photo;
use App\Models\SizeVariant;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Whether the original of a photo may be resized (Feature 126, Q-126-05 A).
 *
 * Reads the photo row, its size variants, the order items and the shop
 * offers (`purchasables`): whether the original is a symbolic link or an
 * animated PNG or WebP is checked by {@see ResizeOriginal} on the file itself.
 */
class Eligibility
{
	public function __construct(
		private readonly ResizableFormats $formats,
	) {
	}

	/**
	 * @return ResizeSkipReason|null null when the original may be resized
	 */
	public function check(Photo $photo): ?ResizeSkipReason
	{
		return match (true) {
			$photo->isVideo() => ResizeSkipReason::VIDEO,
			$photo->isRaw() => ResizeSkipReason::RAW,
			$photo->mime_type === 'image/gif' => ResizeSkipReason::GIF,
			$photo->is_360 === true => ResizeSkipReason::PANORAMA_360,
			!in_array($photo->mime_type, $this->formats->mimeTypes(), true) => ResizeSkipReason::UNSUPPORTED_FORMAT,
			$photo->size_variants->getOriginal() === null => ResizeSkipReason::NO_ORIGINAL,
			self::isSold($photo->size_variants->getOriginal()) => ResizeSkipReason::SOLD,
			self::isOfferedInShop($photo) => ResizeSkipReason::PURCHASABLE,
			default => null,
		};
	}

	/**
	 * An order item references the original: resizing it would change what
	 * its buyer downloads (Q-126-13 A, same rule as the delete of Feature 112).
	 */
	private static function isSold(SizeVariant $original): bool
	{
		return DB::table('order_items')->where('size_variant_id', '=', $original->id)->exists();
	}

	/**
	 * The shop offers the photo: an original that can be bought is never
	 * resized, so no sale can be linked while it is (Q-126-15 A).
	 */
	private static function isOfferedInShop(Photo $photo): bool
	{
		return DB::table('photos')
			->where('photos.id', '=', $photo->id)
			->whereExists(fn (Builder $offer): \Illuminate\Database\Query\Builder => self::shopOfferOf($offer, 'photos.id'))
			->exists();
	}

	/**
	 * Subquery matching the shop offers of a photo: one on the photo itself,
	 * or one on an album that contains it, active or not (Q-126-15 A). The
	 * shop writes a row for each sub-album an offer applies to, so parent
	 * albums are not read.
	 *
	 * @param string $photo_id_column qualified photo id column of the outer query
	 */
	public static function shopOfferOf(Builder $query, string $photo_id_column): Builder
	{
		return $query->select(DB::raw(1))
			->from('purchasables as pu')
			->where(fn (Builder $offer) => $offer
				->whereColumn('pu.photo_id', '=', $photo_id_column)
				->orWhere(fn (Builder $album_offer) => $album_offer
					->whereNull('pu.photo_id')
					->whereExists(fn (Builder $link) => $link
						->select(DB::raw(1))
						->from(PA::PHOTO_ALBUM . ' as pa')
						->whereColumn('pa.album_id', '=', 'pu.album_id')
						->whereColumn('pa.photo_id', '=', $photo_id_column))));
	}
}
