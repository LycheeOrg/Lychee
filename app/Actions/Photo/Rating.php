<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Photo;

use App\Events\PhotoRatingChanged;
use App\Exceptions\ConflictingPropertyException;
use App\Jobs\EmbedMetadataJob;
use App\Jobs\RecomputePhotoBucketsJob;
use App\Models\Photo;
use App\Models\PhotoRating;
use App\Models\Statistics;
use App\Models\User;
use App\Repositories\ConfigManager;
use Illuminate\Support\Facades\DB;

class Rating
{
	/** Number of times the rating transaction is attempted when it hits a deadlock. */
	private const int TRANSACTION_ATTEMPTS = 3;

	public function __construct(
		private readonly ConfigManager $config_manager,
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
			// The locking reads on photo_ratings below take a gap lock on MySQL/MariaDB
			// when the user has not rated the photo yet. Two ratings of *different*
			// photos can share that gap and deadlock on their inserts, in which case
			// InnoDB rolls one of them back. The transaction only touches the
			// database, so it is safe to run it again on a concurrency error.
			DB::transaction(function () use ($photo, $user, $rating): void {
				// Ensure statistics record exists atomically (Q001-07)
				Statistics::firstOrCreate(
					['photo_id' => $photo->id],
					[
						'album_id' => null,
						'visit_count' => 0,
						'download_count' => 0,
						'favourite_count' => 0,
						'shared_count' => 0,
						'rating_sum' => 0,
						'rating_count' => 0,
					]
				);

				// Lock the statistics row, and re-read it plus any existing
				// rating below via locking reads, so two concurrent rating
				// changes for the same photo serialize on committed data
				// instead of both computing their delta from the same stale
				// snapshot (which can otherwise double-apply a delta and
				// drive rating_sum/rating_count negative).
				$statistics = Statistics::query()->where('photo_id', $photo->id)->lockForUpdate()->firstOrFail();

				if ($rating > 0) {
					// Find existing rating by this user for this photo
					$existing_rating = PhotoRating::where('photo_id', $photo->id)
						->where('user_id', $user->id)
						->lockForUpdate()
						->first();

					if ($existing_rating !== null) {
						// Update: adjust statistics delta
						$delta = $rating - $existing_rating->rating;
						$statistics->rating_sum += $delta;
						$existing_rating->rating = $rating;
						$existing_rating->save();
					} else {
						// Insert: create new rating and increment statistics
						PhotoRating::create([
							'photo_id' => $photo->id,
							'user_id' => $user->id,
							'rating' => $rating,
						]);
						$statistics->rating_sum += $rating;
						$statistics->rating_count++;
					}

					$statistics->save();
				} else {
					// Rating == 0: remove rating (idempotent, Q001-06)
					$existing_rating = PhotoRating::where('photo_id', $photo->id)
						->where('user_id', $user->id)
						->lockForUpdate()
						->first();

					if ($existing_rating !== null) {
						$statistics->rating_sum -= $existing_rating->rating;
						$statistics->rating_count--;
						$statistics->save();
						$existing_rating->delete();
					}
					// If no existing rating, do nothing (idempotent)
				}

				// Sync rating_avg to photo (FR-009-14, Q-009-05)
				// Calculate average with 4 decimal precision or NULL if no ratings
				$photo->rating_avg = $statistics->rating_count > 0
					? number_format($statistics->rating_sum / $statistics->rating_count, 4, '.', '')
					: null;
				$photo->save();
			}, self::TRANSACTION_ATTEMPTS);

			// rating_avg is a bucket-relevant column - recompute every album
			// this photo is linked into whenever it actually changed. Must
			// be captured before refresh() below, which resets the model's
			// own change tracking.
			$rating_avg_changed = $photo->wasChanged('rating_avg');

			// Reload photo with fresh statistics
			$photo->refresh();

			RecomputePhotoBucketsJob::dispatchIf($rating_avg_changed, $photo->id);

			PhotoRatingChanged::dispatch($photo->id);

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
