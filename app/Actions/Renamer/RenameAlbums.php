<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Renamer;

use App\Events\AlbumSaved;
use App\Metadata\Renamer\AlbumRenamer;
use App\Models\Album;
use App\Models\BaseAlbumImpl;
use App\Services\TitleSplitter;
use Illuminate\Support\Collection;

class RenameAlbums
{
	private const CHUNK_SIZE = 100;

	/**
	 * Rename albums based on the user's renamer rules.
	 *
	 * @param int             $user_id   The user ID
	 * @param array<string>   $album_ids Album IDs to rename
	 * @param array<int>|null $rule_ids  The rule IDs to apply (null = all enabled rules)
	 *
	 * @return void
	 */
	public function execute(
		int $user_id,
		array $album_ids,
		?array $rule_ids = null,
	): void {
		$album_renamer = new AlbumRenamer($user_id, $rule_ids);

		Album::query()
			->whereIn('id', $album_ids)
			// Process by chunks of self::CHUNK_SIZE to avoid memory issues
			->chunkById(self::CHUNK_SIZE, function (Collection $albums) use ($album_renamer): void {
				$values = $albums->map(fn (Album $album): array => $this->buildUpdateValues($album, $album_renamer))->all();

				// Make a batch update to update all photo titles at once
				$album_instance = new BaseAlbumImpl();
				// https://github.com/mavinoo/laravelBatch
				batch()->update($album_instance, $values, 'id');

				// FR-092-12: the bulk write bypasses Eloquent, so every renamed
				// album gets the same `AlbumSaved` as `PATCH /Album`: its own
				// `bucket_key` is recomputed and its parent's listing flushed.
				$renamed = $albums->toBase()->filter(fn (Album $album, int $index): bool => $values[$index]['title'] !== $album->title)->values();
				AlbumSaved::dispatchIf(
					$renamed->isNotEmpty(),
					$renamed->map(fn (Album $album) => $album->id)->all(),
					$renamed->map(fn (Album $album) => $album->parent_id)->all(),
				);
			});
	}

	/**
	 * Build the update values for a single album, applying the renamer rules and re-splitting the title.
	 *
	 * @param Album        $album
	 * @param AlbumRenamer $album_renamer
	 *
	 * @return array{id:string,title:string,title_base:string,title_index:int}
	 */
	private function buildUpdateValues(Album $album, AlbumRenamer $album_renamer): array
	{
		$title = $album_renamer->handle($album->title);
		$title_split = TitleSplitter::split($title);

		return [
			'id' => $album->id,
			'title' => $title,
			'title_base' => $title_split->base,
			'title_index' => $title_split->index,
		];
	}
}
