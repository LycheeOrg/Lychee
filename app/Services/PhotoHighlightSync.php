<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Services;

use App\Assets\DbBool;
use App\Constants\PhotoAlbum as PA;
use App\Constants\QueryLimits;
use App\Events\PhotoHighlightToggled;
use Illuminate\Support\Facades\DB;

/**
 * Keeps `photos.is_highlighted` derived from the `photo_album` rows
 * (Feature 129, FR-129-09, ADR-129-01): a photo is highlighted when at least
 * one of its album rows is highlighted.
 *
 * Every writer of `photo_album` calls this after it changes rows; nothing
 * sets `photos.is_highlighted` directly.
 */
class PhotoHighlightSync
{
	/**
	 * Recompute `photos.is_highlighted` for the given photos.
	 *
	 * @param string[] $photo_ids
	 *
	 * @return string[] ids of the photos whose value changed
	 */
	public function recompute(array $photo_ids): array
	{
		$changed = [];
		foreach (array_chunk(array_values(array_unique($photo_ids)), QueryLimits::ID_CHUNK_SIZE) as $chunk) {
			$changed = array_merge($changed, $this->recomputeChunk($chunk));
		}

		return $changed;
	}

	/**
	 * Recompute, then dispatch {@see PhotoHighlightToggled} for the photos
	 * whose value changed, so the Highlighted smart album, search and covers
	 * follow (NFR-129-04). For writers that do not dispatch it themselves.
	 *
	 * @param string[] $photo_ids
	 */
	public function recomputeAndNotify(array $photo_ids): void
	{
		$changed = $this->recompute($photo_ids);
		PhotoHighlightToggled::dispatchIf($changed !== [], $changed);
	}

	/**
	 * @param string[] $chunk
	 *
	 * @return string[]
	 */
	private function recomputeChunk(array $chunk): array
	{
		$rows = DB::table('photos')
			->select(['photos.id', 'photos.is_highlighted'])
			->selectRaw('EXISTS(SELECT 1 FROM ' . PA::PHOTO_ALBUM . ' WHERE ' . PA::PHOTO_ID . ' = photos.id AND ' . PA::IS_HIGHLIGHTED . ' = ?) AS derived', [true])
			->whereIn('photos.id', $chunk)
			->get();

		$to_set = [];
		$to_clear = [];
		foreach ($rows as $row) {
			$current = DbBool::parse($row->is_highlighted);
			$derived = DbBool::parse($row->derived);
			if ($current === $derived) {
				continue;
			}
			if ($derived) {
				$to_set[] = $row->id;
			} else {
				$to_clear[] = $row->id;
			}
		}

		$this->write($to_set, true);
		$this->write($to_clear, false);

		return array_merge($to_set, $to_clear);
	}

	/**
	 * @param string[] $photo_ids
	 */
	private function write(array $photo_ids, bool $is_highlighted): void
	{
		if ($photo_ids === []) {
			return;
		}

		DB::table('photos')->whereIn('id', $photo_ids)->update(['is_highlighted' => $is_highlighted]);
	}
}
