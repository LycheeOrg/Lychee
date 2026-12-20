<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Actions\Photo\XmpData;

use App\Enum\XmpReadFailure;
use App\Models\Photo;
use App\Models\PhotoLightroomEdit;
use Safe\Exceptions\JsonException;
use function Safe\json_encode;

/**
 * Stores the Lightroom develop settings read from a photo's file (Feature
 * 132, FR-132-02, DO-132-01).
 *
 * The photo always gets a row, its settings `null` when the file has no
 * develop edit (D2), so the backfill knows it was checked. An import or a
 * resync replaces the row: the file is the source of truth (D6). The
 * backfill only fills ({@see SaveLightroomEdit::backfill()}): a photo it
 * could not read records why (`failure`, Q-132-11 A), and a later
 * successful read clears it.
 */
class SaveLightroomEdit
{
	/** Larger raw settings are not stored (FR-132-02). */
	public const MAX_JSON_BYTES = 1024 * 1024;

	/**
	 * @param array<string,mixed>|null $settings `PHPExif\LightroomEdit::$rawSettings`
	 * @param XmpReadFailure|null      $failure  why the file could not be read, `null` when it could
	 *
	 * @return bool whether the photo gained or lost its edit (`has_lightroom_edits`, FR-132-18)
	 */
	public function do(Photo $photo, ?array $settings, ?XmpReadFailure $failure = null): bool
	{
		$had_edit = PhotoLightroomEdit::query()->whereKey($photo->id)->whereNotNull('settings')->exists();
		$bounded = self::withinBounds($settings);

		// One statement: a row the backfill inserts meanwhile is replaced, never collided with.
		PhotoLightroomEdit::query()->upsert(
			[['photo_id' => $photo->id, 'settings' => self::encoded($bounded), 'failure' => $failure?->value]],
			['photo_id'],
			['settings', 'failure'],
		);

		return $had_edit !== ($bounded !== null);
	}

	/**
	 * Stores what the backfill read, in one statement each so nothing slips
	 * in between: a new row, or the row of a photo that could not be read
	 * before. A row without failure was completed after the job was queued
	 * (an import or a duplicate resync, which may have read a sidecar) and is
	 * never replaced. Every write stamps `updated_at`: retries take the
	 * photos tried least recently first.
	 *
	 * @param array<string,mixed>|null $settings `PHPExif\LightroomEdit::$rawSettings`
	 * @param XmpReadFailure|null      $failure  why the file could not be read, `null` when it could
	 *
	 * @return bool whether the row was written
	 */
	public function backfill(Photo $photo, ?array $settings, ?XmpReadFailure $failure = null): bool
	{
		$now = now();
		$values = [
			'settings' => self::encoded(self::withinBounds($settings)),
			'failure' => $failure?->value,
			'updated_at' => $now,
		];

		$inserted = PhotoLightroomEdit::query()->insertOrIgnore(['photo_id' => $photo->id, 'created_at' => $now] + $values);

		return $inserted > 0 || PhotoLightroomEdit::query()->whereKey($photo->id)->whereNotNull('failure')->update($values) > 0;
	}

	/**
	 * Whether the backfill still has to check the photo: it has no row, or
	 * its file could not be read.
	 */
	public function isBackfillPending(Photo $photo): bool
	{
		return !PhotoLightroomEdit::query()->whereKey($photo->id)->whereNull('failure')->exists();
	}

	/**
	 * The settings as the model's `array` cast stores them: query writes
	 * bypass the cast.
	 *
	 * @param array<string,mixed>|null $settings
	 */
	private static function encoded(?array $settings): ?string
	{
		return $settings === null ? null : json_encode($settings);
	}

	/**
	 * @param array<string,mixed>|null $settings
	 *
	 * @return array<string,mixed>|null
	 */
	private static function withinBounds(?array $settings): ?array
	{
		if ($settings === null || $settings === []) {
			return null;
		}

		try {
			return strlen(json_encode($settings)) > self::MAX_JSON_BYTES ? null : $settings;
		} catch (JsonException) {
			return null;
		}
	}
}
