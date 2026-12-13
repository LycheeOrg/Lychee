<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Actions\Photo;

use App\Events\PhotoRatingChanged;
use App\Jobs\RecomputePhotoBucketsJob;
use App\Models\Photo;
use App\Models\PhotoRating;
use App\Models\Statistics;
use Illuminate\Support\Facades\DB;

/**
 * Writes a user's star rating of a photo and what follows from it:
 * statistics, `photos.rating_avg`, the photo buckets and the listing caches.
 *
 * Shared by {@link Rating} (a user rating a photo, which also embeds the
 * owner's rating into the file) and the XMP import (Feature 131, FR-131-03),
 * whose rating came from the file and is never embedded back.
 */
class WriteRating
{
	/** Number of times the rating transaction is attempted when it hits a deadlock. */
	private const int TRANSACTION_ATTEMPTS = 3;

	/**
	 * @param Photo $photo   The photo to rate
	 * @param int   $user_id The user rating the photo
	 * @param int   $rating  The rating value (0-5, where 0 removes the rating)
	 *
	 * @return bool whether `photos.rating_avg` changed
	 */
	public function do(Photo $photo, int $user_id, int $rating): bool
	{
		// The locking reads on photo_ratings below take a gap lock on MySQL/MariaDB
		// when the user has not rated the photo yet. Two ratings of *different*
		// photos can share that gap and deadlock on their inserts, in which case
		// InnoDB rolls one of them back. The transaction only touches the
		// database, so it is safe to run it again on a concurrency error.
		DB::transaction(function () use ($photo, $user_id, $rating): void {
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

			$existing_rating = PhotoRating::where('photo_id', $photo->id)
				->where('user_id', $user_id)
				->lockForUpdate()
				->first();

			if ($rating > 0) {
				if ($existing_rating !== null) {
					// Update: adjust statistics delta
					$statistics->rating_sum += $rating - $existing_rating->rating;
					$existing_rating->rating = $rating;
					$existing_rating->save();
				} else {
					// Insert: create new rating and increment statistics
					PhotoRating::create([
						'photo_id' => $photo->id,
						'user_id' => $user_id,
						'rating' => $rating,
					]);
					$statistics->rating_sum += $rating;
					$statistics->rating_count++;
				}

				$statistics->save();
			} elseif ($existing_rating !== null) {
				// Rating == 0: remove rating (idempotent, Q001-06)
				$statistics->rating_sum -= $existing_rating->rating;
				$statistics->rating_count--;
				$statistics->save();
				$existing_rating->delete();
			}

			// Sync rating_avg to photo (FR-009-14, Q-009-05)
			// Calculate average with 4 decimal precision or NULL if no ratings
			$photo->rating_avg = $statistics->rating_count > 0
				? number_format($statistics->rating_sum / $statistics->rating_count, 4, '.', '')
				: null;
			$photo->save();
		}, self::TRANSACTION_ATTEMPTS);

		// rating_avg is a bucket-relevant column - recompute every album
		// this photo is linked into whenever it actually changed.
		$rating_avg_changed = $photo->wasChanged('rating_avg');

		RecomputePhotoBucketsJob::dispatchIf($rating_avg_changed, $photo->id);

		PhotoRatingChanged::dispatch($photo->id);

		return $rating_avg_changed;
	}
}
