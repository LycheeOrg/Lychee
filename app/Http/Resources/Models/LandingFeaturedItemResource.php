<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Http\Resources\Models;

use App\Enum\LandingFeaturedItemType;
use App\Models\LandingFeaturedItem;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Admin CRUD projection of a LandingFeaturedItem (raw DB row shape),
 * with the title of the photo or album it features so the admin list can name it.
 */
#[TypeScript()]
class LandingFeaturedItemResource extends Data
{
	public string $id;
	public LandingFeaturedItemType $item_type;
	public string $item_id;
	/** Title of the featured photo or album: null once it no longer exists. */
	public ?string $title;
	public int $sort_order;
	public bool $enabled;
	public Carbon $created_at;
	public Carbon $updated_at;

	public function __construct(LandingFeaturedItem $landing_featured_item, ?string $title)
	{
		$this->id = $landing_featured_item->id;
		$this->item_type = $landing_featured_item->item_type;
		$this->item_id = $landing_featured_item->item_id;
		$this->title = $title;
		$this->sort_order = $landing_featured_item->sort_order;
		$this->enabled = $landing_featured_item->enabled;
		$this->created_at = $landing_featured_item->created_at;
		$this->updated_at = $landing_featured_item->updated_at;
	}

	/**
	 * Resources for the items, each with the title of what it features: one query per item type.
	 *
	 * @param Collection<int,LandingFeaturedItem> $items
	 *
	 * @return Collection<int,LandingFeaturedItemResource>
	 */
	public static function withTitles(Collection $items): Collection
	{
		$titles = [
			LandingFeaturedItemType::PHOTO->value => self::titles('photos', $items, LandingFeaturedItemType::PHOTO),
			LandingFeaturedItemType::ALBUM->value => self::titles('base_albums', $items, LandingFeaturedItemType::ALBUM),
		];

		return $items->map(fn (LandingFeaturedItem $item): self => new self($item, $titles[$item->item_type->value][$item->item_id] ?? null));
	}

	public static function withTitle(LandingFeaturedItem $item): self
	{
		return self::withTitles(collect([$item]))->firstOrFail();
	}

	/**
	 * @param Collection<int,LandingFeaturedItem> $items
	 *
	 * @return array<string,string> titles keyed by id, for the items of the given type
	 */
	private static function titles(string $table, Collection $items, LandingFeaturedItemType $type): array
	{
		$ids = $items->filter(fn (LandingFeaturedItem $item): bool => $item->item_type === $type)->pluck('item_id')->all();
		if ($ids === []) {
			return [];
		}

		/** @var array<string,string> */
		return DB::table($table)->whereIn('id', $ids)->pluck('title', 'id')->all();
	}
}
