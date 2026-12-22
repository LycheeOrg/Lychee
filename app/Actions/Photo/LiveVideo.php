<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Photo;

use App\Actions\Photo\Versions\VersionChecksums;
use App\Enum\SizeVariantType;
use App\Enum\StorageDiskType;
use App\Models\Photo;
use App\Models\Scopes\CurrentVersionScope;
use App\Models\SizeVariant;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Feature 137 (FR-137-01, FR-137-02, FR-137-04): the video of a live photo
 * is a size variant of type `LIVE`, with its own path, disk and file size,
 * and its hash in `photo_version_checksums`. It carries the dimensions of
 * the still, as a RAW does, and stays at version 0 (FR-137-08).
 */
class LiveVideo
{
	public const COLUMN = 'has_live';

	public function __construct(
		private readonly VersionChecksums $checksums,
	) {
	}

	/**
	 * Gives the photo its live video, or points its existing one at a new
	 * file (a clip encoded again keeps its row).
	 *
	 * @param string|null $checksum hash of the video file; null leaves the hash as it is
	 */
	public function attach(Photo $photo, string $short_path, StorageDiskType $disk, int $filesize, ?string $checksum): SizeVariant
	{
		$live = DB::transaction(function () use ($photo, $short_path, $disk, $filesize, $checksum): SizeVariant {
			// One writer at a time per photo, and its rows read again under the lock: the caller's
			// variants may have been loaded before another upload attached the video (two partners
			// of one still), or before a rotation or a resize changed the original.
			Photo::query()->whereKey($photo->id)->lockForUpdate()->first();
			$variants = SizeVariant::query()->where('photo_id', '=', $photo->id)->whereIn('type', [SizeVariantType::ORIGINAL, SizeVariantType::LIVE])->get()->keyBy(fn (SizeVariant $variant): int => $variant->type->value);
			$original = $variants->get(SizeVariantType::ORIGINAL->value);
			$live = $variants->get(SizeVariantType::LIVE->value)
				?? new SizeVariant(['photo_id' => $photo->id, 'type' => SizeVariantType::LIVE, 'version' => SizeVariant::CURRENT_VERSION]);
			$live->short_path = $short_path;
			$live->storage_disk = $disk;
			$live->filesize = $filesize;
			$live->width = $original->width ?? 0;
			$live->height = $original->height ?? 0;
			$live->ratio = $original->ratio ?? 1;
			$live->save();
			// Under the same lock, so the row never holds one writer's file and another's hash.
			if ($checksum !== null) {
				$this->checksums->record($live, $checksum, $checksum);
			}

			return $live;
		});
		// The caller's collection may hold nothing, or rows read before the lock: hand it those just written.
		$photo->unsetRelation('size_variants');
		$photo->load('size_variants');

		// The row just written stands in when the photo was deleted between the commit and the reload.
		return $photo->size_variants->getLive() ?? $live;
	}

	/**
	 * Adds the column {@see self::COLUMN} to a listing over `photos`: 1
	 * when the photo has a live video, null otherwise. One sub-select on
	 * the unique (`photo_id`, `type`, `version`) index, no further query
	 * (NFR-137-01).
	 *
	 * @template T of \Illuminate\Database\Eloquent\Builder|Builder
	 *
	 * @param T $query
	 *
	 * @return T
	 */
	public static function addColumn($query)
	{
		return $query->selectSub(self::rows()->whereColumn('size_variants.photo_id', '=', 'photos.id')->selectRaw('1')->limit(1), self::COLUMN);
	}

	/**
	 * IDs of the photos with a live video.
	 */
	public static function photoIds(): Builder
	{
		return self::rows()->whereNotNull('size_variants.photo_id')->select('size_variants.photo_id');
	}

	private static function rows(): Builder
	{
		return CurrentVersionScope::only(DB::table('size_variants'), 'size_variants.version')
			->where('size_variants.type', '=', SizeVariantType::LIVE->value);
	}
}
