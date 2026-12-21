<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Photo\Pipes\Version;

use App\Actions\Photo\Versions\VersionChecksums;
use App\Actions\Photo\Versions\VersionShifter;
use App\DTO\PhotoCreate\VersionDTO;
use App\Models\Photo;
use App\Services\MonthDayKey;
use Illuminate\Support\Facades\DB;

/**
 * Feature 134 (FR-134-05, NFR-134-02, ADR-134-01): makes the pending set the
 * current version.
 *
 * One short transaction, photo row locked: the photo row is saved with the
 * new file's fields and the versions are shifted, so a reader sees either
 * the previous image with its fields or the new one with its own.
 */
class PromoteVersion extends AbstractVersionPipe
{
	public function __construct(
		private readonly VersionShifter $shifter,
	) {
	}

	protected function execute(VersionDTO $state, \Closure $next): VersionDTO
	{
		self::switchVersion($state->photo, fn () => $this->shifter->promotePending($state->photo->id));

		return $next($state);
	}

	/**
	 * Saves the photo row, runs `$shift` and reloads the current variants in
	 * one transaction, photo row locked. Shared with making an older version
	 * current (FR-134-16).
	 *
	 * Nothing that can fail runs after the commit: a failed upload discards
	 * its files ({@see \App\Actions\Photo\Create}), which must never happen
	 * to files that became current.
	 *
	 * @param \Closure(): void $shift
	 */
	public static function switchVersion(Photo $photo, \Closure $shift): void
	{
		DB::transaction(function () use ($photo, $shift): void {
			// The photo may have gone to the trash meanwhile: the switch fails then.
			Photo::query()->whereKey($photo->id)->lockForUpdate()->firstOrFail();
			// DO-134-09: the replaced version keeps the hashes the row was loaded with, before they are overwritten.
			resolve(VersionChecksums::class)->keepCurrent($photo);
			// FR-106-03: assigned at every write of `taken_at`.
			$photo->month_day_key = MonthDayKey::of($photo->taken_at, $photo->created_at ?? now());
			$photo->save();
			$shift();
			$photo->unsetRelation('size_variants');
			$photo->load('size_variants');
		});
	}

	protected function getSpanName(): string
	{
		return 'photo.version.promote';
	}
}
