<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Photo\ResizeOriginal;

use App\Actions\SizeVariant\Delete as DeleteSizeVariants;
use App\Enum\SizeVariantType;
use App\Image\ResizableFormats;
use App\Models\Builders\PhotoBuilder;
use App\Models\Photo;
use App\Models\Scopes\CurrentVersionScope;
use Illuminate\Database\Query\Builder as BaseBuilder;
use Illuminate\Support\Facades\DB;

/**
 * Existing photos whose original exceeds the auto-resize limits
 * (Feature 126, FR-126-08, FR-126-09).
 *
 * Same eligibility as {@see Eligibility} as far as the database tells:
 * resizable MIME types, not a 360° photo, not sold, not offered in the shop.
 * Symbolic links and animated PNG or WebP files are invisible here: the job
 * skips them, and records them with its failures in {@see ResizeSkips::TABLE},
 * which this query leaves out (DO-126-02, ADR-126-02).
 */
readonly class OversizedOriginalsQuery
{
	// Portable on MySQL, PostgreSQL and SQLite (no GREATEST/LEAST).
	private const string LONG_SIDE = 'CASE WHEN size_variants.width >= size_variants.height THEN size_variants.width ELSE size_variants.height END';
	private const string SHORT_SIDE = 'CASE WHEN size_variants.width >= size_variants.height THEN size_variants.height ELSE size_variants.width END';

	public function __construct(
		private ResizableFormats $formats,
	) {
	}

	/**
	 * Oldest first (by id), so batches progress through the library.
	 *
	 * @return PhotoBuilder<Photo>
	 */
	public function query(ResizeSettings $settings): PhotoBuilder
	{
		return Photo::query()
			->whereIn('photos.mime_type', $this->formats->mimeTypes())
			->where(fn ($q) => $q->whereNull('photos.is_360')->orWhere('photos.is_360', '=', false))
			->whereExists(fn (BaseBuilder $q) => $q
				->select(DB::raw(1))
				->from('size_variants')
				->whereColumn('size_variants.photo_id', '=', 'photos.id')
				->where('size_variants.type', '=', SizeVariantType::ORIGINAL->value)
				// Only the current original is resized (Feature 134, FR-134-08).
				->where(fn (BaseBuilder $current): BaseBuilder => CurrentVersionScope::only($current, 'size_variants.version'))
				->where(fn (BaseBuilder $limits) => self::aboveLimits($limits, $settings))
				// Sold originals are never resized (Q-126-13 A).
				->whereNotExists(fn (BaseBuilder $sold): BaseBuilder => DeleteSizeVariants::orderItemOf($sold, 'size_variants.id')))
			// Neither are photos the shop offers (Q-126-15 A).
			->whereNotExists(fn (BaseBuilder $offer): BaseBuilder => Eligibility::shopOfferOf($offer, 'photos.id'))
			->whereNotExists(fn (BaseBuilder $q) => $q
				->select(DB::raw(1))
				->from(ResizeSkips::TABLE)
				->whereColumn(ResizeSkips::TABLE . '.photo_id', '=', 'photos.id'))
			->orderBy('photos.id');
	}

	/**
	 * Long side above a non-zero long limit, or short side above a non-zero short limit.
	 */
	private static function aboveLimits(BaseBuilder $query, ResizeSettings $settings): void
	{
		if ($settings->max_long_edge <= 0 && $settings->max_short_edge <= 0) {
			$query->whereRaw('1 = 0');

			return;
		}
		if ($settings->max_long_edge > 0) {
			$query->orWhereRaw(self::LONG_SIDE . ' > ?', [$settings->max_long_edge]);
		}
		if ($settings->max_short_edge > 0) {
			$query->orWhereRaw(self::SHORT_SIDE . ' > ?', [$settings->max_short_edge]);
		}
	}
}
