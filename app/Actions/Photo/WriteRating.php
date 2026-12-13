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
 * owner's rating into the file) and the XMP import (Feature 132, FR-132-03),
 * whose rating came from the file, is never embedded back and only fills
 * (D6, {@see WriteRating::fill()}).
 */
class WriteRating
{
	/** Number of times the rating transaction is attempted when it hits a deadlock. */
	private const int TRANSACTION_ATTEMPTS = 3;

	/**
	 * Sets, replaces or removes the user's rating.
	 *
	 * @param Photo $photo   The photo to rate
	 * @param int   $user_id The user rating the photo
	 * @param int   $rating  The rating value (0-5, where 0 removes the rating)
	 *
	 * @return bool whether `photos.rating_avg` changed
	 */
	public function do(Photo $photo, int $user_id, int $rating): bool
	{
		return $this->write($photo, $user_id, $rating, replace: true);
	}

	/**
	 * Gives the user's rating only when they have none: an existing rating is
	 * kept, decided under the statistics lock so a rating committed meanwhile
	 * is never overwritten (Feature 132, D6).
	 *
	 * @param Photo $photo   The photo to rate
	 * @param int   $user_id The user rating the photo
	 * @param int   $rating  The rating value (1-5)
	 *
	 * @return bool whether `photos.rating_avg` changed
	 */
	public function fill(Photo $photo, int $user_id, int $rating): bool
	{
		return $this->write($photo, $user_id, $rating, replace: false);
	}

	private function write(Photo $photo, int $user_id, int $rating, bool $replace): bool
	{
		// The locking reads on photo_ratings below take a gap lock on MySQL/MariaDB
		// when the user has not rated the photo yet. Two ratings of *different*
		// photos can share that gap and deadlock on their inserts, in which case
		// InnoDB rolls one of them back. The transaction only touches the
		// database, so it is safe to run it again on a concurrency error.
		/** @var array{previous:?string,average:?string}|null $averages */
		$averages = DB::transaction(function () use ($photo, $user_id, $rating, $replace): ?array {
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

			if (!$replace && $existing_rating !== null) {
				return null;
			}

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

			// Sync rating_avg to photo (FR-009-14, Q-009-05), compared with the
			// stored value read under lock, never with the caller's model: a
			// model loaded before another rating changed would hide the write.
			$previous = self::normalised($photo->newQueryWithoutScopes()->whereKey($photo->id)->lockForUpdate()->value('rating_avg'));
			$average = self::average($statistics);
			if ($previous !== $average) {
				$photo->newQueryWithoutScopes()->whereKey($photo->id)->update(['rating_avg' => $average]);
			}

			return ['previous' => $previous, 'average' => $average];
		}, self::TRANSACTION_ATTEMPTS);

		if ($averages === null) {
			return false;
		}

		$photo->rating_avg = $averages['average'];
		$photo->syncOriginalAttribute('rating_avg');

		// rating_avg is a bucket-relevant column - recompute every album
		// this photo is linked into whenever it actually changed.
		$rating_avg_changed = $averages['previous'] !== $averages['average'];

		RecomputePhotoBucketsJob::dispatchIf($rating_avg_changed, $photo->id);

		PhotoRatingChanged::dispatch($photo->id);

		return $rating_avg_changed;
	}

	/**
	 * The average with 4 decimals, `null` without ratings.
	 */
	private static function average(Statistics $statistics): ?string
	{
		return $statistics->rating_count > 0
			? number_format($statistics->rating_sum / $statistics->rating_count, 4, '.', '')
			: null;
	}

	/**
	 * A stored `rating_avg` as {@see WriteRating::average()} writes it: the
	 * drivers return it as a string, an integer or a float.
	 */
	private static function normalised(mixed $stored): ?string
	{
		return is_numeric($stored) ? number_format((float) $stored, 4, '.', '') : null;
	}
}
