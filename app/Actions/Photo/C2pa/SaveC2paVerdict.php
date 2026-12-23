<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Photo\C2pa;

use App\Metadata\C2pa\C2paVerdict;
use App\Models\PhotoC2pa;
use function Safe\json_encode;

/**
 * Stores the verdict on the Content Credentials of a file of a photo
 * (Feature 138, DO-138-01), keyed by its size variant (D16).
 *
 * A checked file always gets a row, so the backfill knows it was checked
 * (D4). The import replaces the row: it saw the file as uploaded. The
 * backfill only fills ({@see SaveC2paVerdict::backfill()}); the re-check
 * refreshes what a newer trust list can change
 * ({@see SaveC2paVerdict::recheck()}).
 */
class SaveC2paVerdict
{
	/**
	 * Stores the verdict of an import.
	 *
	 * @param int  $size_variant_id  the checked file (D16)
	 * @param bool $is_upload_check  the file was checked as uploaded
	 * @param bool $is_file_modified Lychee rewrote the checked file since (FR-138-05)
	 */
	public function do(int $size_variant_id, C2paVerdict $verdict, bool $is_upload_check, bool $is_file_modified): void
	{
		$now = now();

		// One statement: a row the backfill inserts meanwhile is replaced, never collided with.
		PhotoC2pa::query()->upsert(
			[['size_variant_id' => $size_variant_id, 'created_at' => $now, 'updated_at' => $now, 'is_upload_check' => $is_upload_check, 'is_file_modified' => $is_file_modified] + self::values($verdict)],
			['size_variant_id'],
			['state', 'trust_list', 'report', 'failure', 'validator_version', 'trust_revision', 'is_upload_check', 'is_file_modified', 'updated_at'],
		);
	}

	/**
	 * Stores what the backfill found, in one statement each so nothing
	 * slips in between: a new row, or the row of a photo that could not be
	 * checked before. A row without failure was written after the job was
	 * queued and is never replaced. Every write stamps `updated_at`:
	 * retries take the photos tried least recently first.
	 *
	 * @param bool $is_file_modified Lychee is known to have rewritten the stored file since the upload
	 *
	 * @return bool whether the row was written
	 */
	public function backfill(int $size_variant_id, C2paVerdict $verdict, bool $is_file_modified): bool
	{
		$now = now();
		$values = ['is_upload_check' => false, 'is_file_modified' => $is_file_modified, 'updated_at' => $now] + self::values($verdict);

		$inserted = PhotoC2pa::query()->insertOrIgnore(['size_variant_id' => $size_variant_id, 'created_at' => $now] + $values);

		return $inserted > 0 || PhotoC2pa::query()->whereKey($size_variant_id)->whereNotNull('failure')->update($values) > 0;
	}

	/**
	 * Replaces the verdict of a file checked before, after the trust lists
	 * changed (FR-138-18). The file must still be the one that was checked:
	 * a row whose file Lychee rewrote keeps the verdict of the upload. A
	 * check that failed this time changes nothing.
	 *
	 * @return bool whether the row was written
	 */
	public function recheck(int $size_variant_id, C2paVerdict $verdict): bool
	{
		if ($verdict->state === null) {
			return false;
		}

		return PhotoC2pa::query()
			->whereKey($size_variant_id)
			->where('is_file_modified', '=', false)
			->whereNull('failure')
			->update(['updated_at' => now()] + self::values($verdict)) > 0;
	}

	/**
	 * Whether the backfill still has to check the file: it has no row, or
	 * it could not be checked.
	 */
	public function isBackfillPending(int $size_variant_id): bool
	{
		return !PhotoC2pa::query()->whereKey($size_variant_id)->whereNull('failure')->exists();
	}

	/**
	 * The columns a verdict fills. Query writes bypass the model's casts,
	 * so the report is encoded here.
	 *
	 * @return array<string,string|null>
	 */
	private static function values(C2paVerdict $verdict): array
	{
		return [
			'state' => $verdict->state?->value,
			'trust_list' => $verdict->trust_list?->value,
			'report' => $verdict->report === null ? null : json_encode($verdict->report),
			'failure' => $verdict->failure?->value,
			'validator_version' => $verdict->validator_version,
			'trust_revision' => $verdict->trust_revision,
		];
	}
}
