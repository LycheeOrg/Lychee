<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Photo\Versions;

use App\Enum\SizeVariantType;
use App\Models\Photo;
use App\Models\SizeVariant;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Feature 134 (DO-134-09, Q-134-23 A, Q-134-24 A): the hashes of older
 * versions. The photo row's `checksum` (file as stored) and
 * `original_checksum` (file as received) describe the current version; when
 * it stops being current, the pair is kept here under its original, so its
 * file is still recognised as the photo's (N6). Version shifts move no row:
 * the original keeps its id. Rows go with their original (cascade).
 */
class VersionChecksums
{
	public const TABLE = 'photo_version_checksums';

	/**
	 * Keeps the pair the photo row was loaded with for its current original,
	 * before that version stops being current (inside the switch).
	 */
	public function keepCurrent(Photo $photo): void
	{
		$original_id = SizeVariant::query()
			->where('photo_id', '=', $photo->id)
			->where('type', '=', SizeVariantType::ORIGINAL)
			->value('id');
		if ($original_id === null) {
			return;
		}

		DB::table(self::TABLE)->updateOrInsert(
			['size_variant_id' => $original_id],
			['checksum' => $photo->getRawOriginal('checksum'), 'original_checksum' => $photo->getRawOriginal('original_checksum')],
		);
	}

	/**
	 * The pair kept for an older version's original, null when none was kept.
	 *
	 * @return array{checksum:string,original_checksum:string}|null
	 */
	public function kept(int $size_variant_id): ?array
	{
		$row = DB::table(self::TABLE)->where('size_variant_id', '=', $size_variant_id)->first(['checksum', 'original_checksum']);

		return $row === null ? null : ['checksum' => $row->checksum, 'original_checksum' => $row->original_checksum];
	}

	/**
	 * Forgets the pair of a version becoming current again: the photo row holds it then.
	 */
	public function forget(int $size_variant_id): void
	{
		DB::table(self::TABLE)->where('size_variant_id', '=', $size_variant_id)->delete();
	}

	/**
	 * IDs of the photos one of whose older versions is this file. A sold
	 * original detached from its photo belongs to none.
	 */
	public function photosWith(string $checksum): Builder
	{
		return DB::table(self::TABLE)
			->join('size_variants', 'size_variants.id', '=', self::TABLE . '.size_variant_id')
			->whereNotNull('size_variants.photo_id')
			->where(fn (Builder $query): Builder => $query
				->where(self::TABLE . '.checksum', '=', $checksum)
				->orWhere(self::TABLE . '.original_checksum', '=', $checksum))
			->select('size_variants.photo_id');
	}
}
