<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Photo\Versions;

use App\Enum\SizeVariantType;
use App\Models\SizeVariant;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Feature 134 (DO-134-04, NFR-134-01, ADR-134-01): moves a photo's size
 * variants between versions.
 *
 * Version 0 is current, n ≥ 1 the n-th previous one, -1 the pending set of a
 * new version. MySQL, PostgreSQL and SQLite check the unique index
 * (`photo_id`, `type`, `version`) row by row, so a plain `version + 1` would
 * collide with the next row: each shift goes through scratch values below -1,
 * which exist only inside the transaction. No statement computes a maximum.
 *
 * The RAW variant of version 0 stays current when the set becoming current has
 * no RAW of its own (Q-134-01): an edited export keeps the camera file.
 *
 * Callers hold the photo's file lock ({@see \App\Actions\Photo\PhotoFileLock}),
 * so no other pending set exists while they shift.
 */
class VersionShifter
{
	/**
	 * Makes the pending set current: versions 0, 1, … become 1, 2, ….
	 */
	public function promotePending(string $photo_id): void
	{
		DB::transaction(function () use ($photo_id): void {
			$keeps_raw = !$this->hasRaw($photo_id, SizeVariant::PENDING_VERSION);
			$this->moveUp($photo_id, null, $keeps_raw);
			$this->rows($photo_id)->where('version', '=', SizeVariant::PENDING_VERSION)->update(['version' => SizeVariant::CURRENT_VERSION]);
		});
	}

	/**
	 * Makes version `$version` (≥ 1) current: versions 0 … `$version` - 1
	 * move up by one, the ones above stay.
	 */
	public function restore(string $photo_id, int $version): void
	{
		DB::transaction(function () use ($photo_id, $version): void {
			$keeps_raw = !$this->hasRaw($photo_id, $version);
			$this->rows($photo_id)->where('version', '=', $version)->update(['version' => SizeVariant::PENDING_VERSION]);
			$this->moveUp($photo_id, $version, $keeps_raw);
			$this->rows($photo_id)->where('version', '=', SizeVariant::PENDING_VERSION)->update(['version' => SizeVariant::CURRENT_VERSION]);
		});
	}

	/**
	 * After version `$deleted` lost its rows, the versions above it move
	 * down by one so numbers stay contiguous.
	 */
	public function closeGap(string $photo_id, int $deleted): void
	{
		DB::transaction(function () use ($photo_id, $deleted): void {
			// $deleted + 1 → -($deleted + 2), …: all ≤ -3, clear of the pending -1.
			$this->rows($photo_id)->where('version', '>', $deleted)->update(['version' => DB::raw('-version - 1')]);
			// -($deleted + 2) → $deleted, …
			$this->rows($photo_id)->where('version', '<=', -2)->update(['version' => DB::raw('-version - 2')]);
		});
	}

	/**
	 * Versions 0 … `$below` - 1 (all when null) move up by one, except the
	 * RAW of version 0 when it stays current.
	 */
	private function moveUp(string $photo_id, ?int $below, bool $keeps_raw): void
	{
		// 0 → -2, 1 → -3, …
		$this->rows($photo_id)
			->where('version', '>=', SizeVariant::CURRENT_VERSION)
			->when($below !== null, fn (Builder $q) => $q->where('version', '<', $below))
			->when($keeps_raw, fn (Builder $q) => $q->where(fn (Builder $not_current_raw) => $not_current_raw
				->where('type', '<>', SizeVariantType::RAW->value)
				->orWhere('version', '<>', SizeVariant::CURRENT_VERSION)))
			->update(['version' => DB::raw('-version - 2')]);
		// -2 → 1, -3 → 2, …
		$this->rows($photo_id)->where('version', '<=', -2)->update(['version' => DB::raw('-version - 1')]);
	}

	private function hasRaw(string $photo_id, int $version): bool
	{
		return $this->rows($photo_id)->where('version', '=', $version)->where('type', '=', SizeVariantType::RAW->value)->exists();
	}

	/**
	 * The rows that take part in a shift. The live video does not: it belongs
	 * to the photo and stays at version 0 (Feature 137, FR-137-08, Q-137-01 A).
	 */
	private function rows(string $photo_id): Builder
	{
		return DB::table('size_variants')->where('photo_id', '=', $photo_id)->where('type', '<>', SizeVariantType::LIVE->value);
	}
}
