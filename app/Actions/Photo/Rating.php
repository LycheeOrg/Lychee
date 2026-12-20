<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Photo;

use App\Exceptions\ConflictingPropertyException;
use App\Jobs\EmbedMetadataJob;
use App\Models\Photo;
use App\Models\User;
use App\Repositories\ConfigManager;

readonly class Rating
{
	public function __construct(
		private ConfigManager $config_manager,
		private WriteRating $write_rating,
	) {
	}

	/**
	 * Set or update the rating for the photo.
	 *
	 * Handles:
	 * - Creating new ratings (rating > 0, no existing rating)
	 * - Updating existing ratings (rating > 0, existing rating)
	 * - Removing ratings (rating == 0)
	 * - Atomic statistics updates
	 *
	 * The write itself is {@link WriteRating}; this action adds the
	 * embedding of the owner's rating into the file.
	 *
	 * @param Photo $photo  The photo to rate
	 * @param User  $user   The user rating the photo
	 * @param int   $rating The rating value (0-5, where 0 removes the rating)
	 *
	 * @return Photo the photo with refreshed statistics
	 *
	 * @throws ConflictingPropertyException if a database conflict occurs during the transaction
	 */
	public function do(Photo $photo, User $user, int $rating): Photo
	{
		try {
			$this->write_rating->do($photo, $user->id, $rating);

			// Reload photo with fresh statistics
			$photo->refresh();

			// Only the photo owner's own rating gets embedded into the file —
			// EXIF/XMP has room for exactly one "Rating" value, and only the
			// owner's opinion is authoritative for what gets embedded.
			$should_embed = $user->id === $photo->owner_id && $this->config_manager->getValueAsBool('embed_metadata_in_files_enabled');
			EmbedMetadataJob::dispatchIf($should_embed, $photo);

			return $photo;
		} catch (\Throwable $e) {
			throw new ConflictingPropertyException('Failed to update photo rating due to a conflict. Please try again.', $e);
		}
	}
}
