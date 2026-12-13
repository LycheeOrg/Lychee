<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Actions\Photo\XmpData;

use App\Actions\Photo\WriteRating;
use App\Constants\PhotoAlbum as PA;
use App\Enum\ColourLabel;
use App\Enum\CullStatus;
use App\Events\PhotoCullingChanged;
use App\Jobs\RecomputeAlbumStatsJob;
use App\Models\Photo;
use App\Repositories\ConfigManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Maps the XMP rating and colour label of a photo's file onto Lychee values
 * (Feature 132, FR-132-03, FR-132-04, ADR-132-01).
 *
 * - Rating 1 … 5: the photo owner's star rating, when `rating_enabled` is on
 *   (D5). Never embedded back into the file.
 * - Rating -1: cull status `rejected` on the given `photo_album` rows.
 * - Label: the matching {@link ColourLabel} on the given `photo_album` rows.
 *
 * Only fills (D6): an existing owner rating, cull status or label is kept,
 * the rating decided under the rating lock ({@see WriteRating::fill()}).
 * Written whatever the edition and `culling_enabled`, which govern display
 * only. Each step stands alone: a failure is logged and the others still
 * run (NFR-132-01); the result tells the backfill whether to keep the photo
 * for another run.
 */
class ApplyXmpMapping
{
	public function __construct(
		private readonly WriteRating $write_rating,
		private readonly ConfigManager $config_manager,
	) {
	}

	/**
	 * @param Photo       $photo      the photo, saved
	 * @param int|null    $rating     XMP rating, -1 … 5
	 * @param string|null $label      XMP label, as written
	 * @param string[]    $album_ids  albums whose `photo_album` row gets the reject and the label
	 * @param bool        $map_rating whether the rating (stars and reject) is applied
	 * @param bool        $map_label  whether the label is applied
	 *
	 * @return bool whether every step succeeded
	 */
	public function do(Photo $photo, ?int $rating, ?string $label, array $album_ids, bool $map_rating, bool $map_label): bool
	{
		$succeeded = [
			$this->guarded($photo, 'rating', fn () => $this->applyStars($photo, $map_rating ? $rating : null)),
			$this->guarded($photo, 'reject', fn () => $this->applyReject($photo, $map_rating ? $rating : null, $album_ids)),
			$this->guarded($photo, 'label', fn () => $this->applyLabel($photo, $map_label ? $label : null, $album_ids)),
		];

		return !in_array(false, $succeeded, true);
	}

	private function applyStars(Photo $photo, ?int $rating): void
	{
		if (!$this->config_manager->getValueAsBool('rating_enabled') || !in_array($rating, [1, 2, 3, 4, 5], true)) {
			return;
		}

		$this->write_rating->fill($photo, $photo->owner_id, $rating);
	}

	/**
	 * @param string[] $album_ids
	 */
	private function applyReject(Photo $photo, ?int $rating, array $album_ids): void
	{
		if ($rating !== -1) {
			return;
		}

		$changed = $this->fill($photo, $album_ids, PA::CULL_STATUS, CullStatus::UNFLAGGED->value, CullStatus::REJECTED->value);
		foreach ($changed as $album_id) {
			// The automatic cover skips rejects (as SetCullStatus does).
			RecomputeAlbumStatsJob::dispatch($album_id);
		}
	}

	/**
	 * @param string[] $album_ids
	 */
	private function applyLabel(Photo $photo, ?string $label, array $album_ids): void
	{
		$colour = $label === null ? null : ColourLabel::fromXmpLabel($label);
		if ($colour === null) {
			return;
		}

		$this->fill($photo, $album_ids, PA::COLOUR_LABEL, null, $colour->value);
	}

	/**
	 * Sets `$column` to `$value` on the rows of `$album_ids` that still hold
	 * `$empty`, and tells listeners.
	 *
	 * @param string[] $album_ids
	 *
	 * @return string[] the albums whose row changed
	 */
	private function fill(Photo $photo, array $album_ids, string $column, int|string|null $empty, int|string $value): array
	{
		if ($album_ids === []) {
			return [];
		}

		$rows = DB::table(PA::PHOTO_ALBUM)
			->where(PA::PHOTO_ID, '=', $photo->id)
			->whereIn(PA::ALBUM_ID, $album_ids)
			->where($column, '=', $empty);

		/** @var string[] $changed */
		$changed = (clone $rows)->pluck(PA::ALBUM_ID)->all();
		if ($changed === []) {
			return [];
		}

		$rows->update([substr($column, strlen(PA::PHOTO_ALBUM) + 1) => $value]);
		foreach ($changed as $album_id) {
			PhotoCullingChanged::dispatch([$photo->id], $album_id);
		}

		return $changed;
	}

	/**
	 * @return bool whether the step succeeded
	 */
	private function guarded(Photo $photo, string $step, \Closure $apply): bool
	{
		try {
			$apply();

			return true;
		} catch (\Throwable $e) {
			Log::warning('XMP data could not be imported', [
				'photo_id' => $photo->id,
				'step' => $step,
				'exception' => $e::class,
				'message' => $e->getMessage(),
			]);

			return false;
		}
	}
}
