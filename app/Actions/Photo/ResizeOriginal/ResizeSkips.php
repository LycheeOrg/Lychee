<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Actions\Photo\ResizeOriginal;

use App\Enum\OriginalResizeSkipReason;
use App\Enum\ResizeSkipReason;
use App\Enum\ResizeStatus;
use Illuminate\Support\Facades\DB;

/**
 * Photos whose original the resize job could not process (Feature 126,
 * DO-126-02, ADR-126-02): {@see OversizedOriginalsQuery} leaves them out, so
 * Maintenance batches move on to the next originals. A row stays until the
 * photo is deleted (no retry, Q-126-12 A).
 */
final class ResizeSkips
{
	public const string TABLE = 'original_resize_skips';

	/**
	 * The reason to record, or null when the outcome is not recorded: only
	 * skips the file decides and failures would come back in every batch.
	 */
	public static function reasonFor(ResizeOutcome $outcome): ?OriginalResizeSkipReason
	{
		return match (true) {
			$outcome->status === ResizeStatus::FAILED => OriginalResizeSkipReason::FAILED,
			$outcome->reason === ResizeSkipReason::SYMLINK => OriginalResizeSkipReason::SYMLINK,
			$outcome->reason === ResizeSkipReason::ANIMATED => OriginalResizeSkipReason::ANIMATED,
			default => null,
		};
	}

	public static function record(string $photo_id, OriginalResizeSkipReason $reason): void
	{
		DB::table(self::TABLE)->upsert(
			[['photo_id' => $photo_id, 'reason' => $reason->value, 'created_at' => now()]],
			['photo_id'],
			['reason', 'created_at'],
		);
	}
}
