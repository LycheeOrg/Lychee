<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Actions\Photo\XmpData;

use App\Models\Photo;
use App\Models\PhotoLightroomEdit;
use Safe\Exceptions\JsonException;
use function Safe\json_encode;

/**
 * Stores the Lightroom develop settings read from a photo's file (Feature
 * 131, FR-131-02, DO-131-01).
 *
 * The photo always gets a row, its settings `null` when the file has no
 * develop edit (D2), so the backfill knows it was checked. A later read
 * replaces the row: the file is the source of truth (D6).
 */
class SaveLightroomEdit
{
	/** Larger raw settings are not stored (FR-131-02). */
	public const MAX_JSON_BYTES = 1024 * 1024;

	/**
	 * @param array<string,mixed>|null $settings `PHPExif\LightroomEdit::$rawSettings`
	 */
	public function do(Photo $photo, ?array $settings): void
	{
		PhotoLightroomEdit::query()->updateOrCreate(
			['photo_id' => $photo->id],
			['settings' => self::withinBounds($settings)],
		);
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
