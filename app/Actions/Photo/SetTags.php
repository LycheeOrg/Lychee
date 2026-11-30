<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Photo;

use App\Events\PhotoTagsChanged;
use App\Jobs\EmbedMetadataJob;
use App\Models\Photo;
use App\Models\Tag;
use App\Repositories\ConfigManager;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Add tags to photos, or replace them (`PATCH /api/v2/Photo::tags`, MCP `set_photo_tags`).
 */
class SetTags
{
	public function __construct(
		private readonly ConfigManager $config_manager,
	) {
	}

	/**
	 * @param Collection<int,Photo> $photos
	 * @param string[]              $tags
	 */
	public function do(Collection $photos, array $tags, bool $shall_override): void
	{
		$photo_ids = $photos->pluck('id');

		// Fetch existing tags
		$existing_tags = Tag::from($tags);

		// Captured before the mutation below - PhotoTagsChanged::$tag_ids
		// must carry the union of old and new tag IDs (a tag removed by
		// `shall_override` is otherwise unrecoverable once the delete below
		// has run), mirroring PhotoPersonsChanged::$person_ids exactly.
		$old_tag_ids = DB::table('photos_tags')->whereIn('photo_id', $photo_ids)->distinct()->pluck('tag_id')->all();

		DB::transaction(function () use ($shall_override, $existing_tags, $photo_ids): void {
			if ($shall_override) {
				// Delete existing associations for those photos ids if we override the tags
				DB::table('photos_tags')
					->whereIn('photo_id', $photo_ids)
					->delete();
			}

			// Associate the existing tags with the photos
			$existing_tags->each(function (Tag $tag) use ($photo_ids): void {
				$tag->photos()->syncWithoutDetaching($photo_ids);
			});
		});
		PhotoTagsChanged::dispatch($photo_ids->all(), array_values(array_unique([...$old_tag_ids, ...$existing_tags->pluck('id')->all()])));

		if ($this->config_manager->getValueAsBool('embed_metadata_in_files_enabled')) {
			$photos->each(fn (Photo $photo) => EmbedMetadataJob::dispatch($photo));
		}
	}
}
