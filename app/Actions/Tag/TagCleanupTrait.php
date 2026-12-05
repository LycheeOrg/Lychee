<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Tag;

use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

trait TagCleanupTrait
{
	/**
	 * Cleans up tags that are not linked to any photos.
	 */
	protected function cleanupUnusedTags(): void
	{
		$ids = DB::table('tags')
			->select('id')
			->whereNotExists(
				function (Builder $query): void {
					$query->select(DB::raw(1))
						->from('photos_tags')
						->whereColumn('photos_tags.tag_id', 'tags.id');
				}
			)
			->whereNotExists(
				function (Builder $query): void {
					$query->select(DB::raw(1))
						->from('albums_tags')
						->whereColumn('albums_tags.tag_id', 'tags.id');
				}
			)
			->pluck('id')
			->all();

		if (count($ids) === 0) {
			return;
		}

		DB::transaction(function () use ($ids): void {
			// Just to be sure.
			DB::table('photos_tags')
				->whereIn('tag_id', $ids)
				->delete();

			// Remove any links to the tags in albums (should already be empty
			// per the whereNotExists above, but kept for symmetry/safety).
			DB::table('albums_tags')
				->whereIn('tag_id', $ids)
				->delete();

			// Only tag albums which lose a link here may be removed below.
			$affected_album_ids = DB::table('tag_albums_tags')
				->whereIn('tag_id', $ids)
				->pluck('album_id')
				->unique()
				->all();

			// Remove any links to the tags in tag albums.
			DB::table('tag_albums_tags')
				->whereIn('tag_id', $ids)
				->delete();

			// Finally, delete the tags themselves.
			DB::table('tags')
				->whereIn('id', $ids)
				->delete();

			// Also remove the affected tag albums if they do not have any tag left.
			if (count($affected_album_ids) > 0) {
				DB::table('tag_albums')
					->whereIn('id', $affected_album_ids)
					->whereNotExists(
						function (Builder $query): void {
							$query->select(DB::raw(1))
								->from('tag_albums_tags')
								->whereColumn('tag_albums_tags.album_id', 'tag_albums.id');
						}
					)->delete();
			}
		});
	}
}
