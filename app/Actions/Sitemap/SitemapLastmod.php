<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Sitemap;

use App\DTO\SitemapRow;
use Illuminate\Support\Carbon;

/**
 * `<lastmod>` of an album in the sitemap (Feature 117, FR-117-12).
 *
 * The later of the album's own last edit (`updated_at`) and the newest capture
 * date of the photos in it and below it (`max_taken_at`). A capture date in the
 * future (wrong camera clock) is ignored. Both columns are stored in UTC.
 */
final class SitemapLastmod
{
	/**
	 * @param SitemapRow $row the album, with its dates as stored
	 * @param int        $now generation time (unix timestamp)
	 *
	 * @return string|null W3C datetime in UTC, or null when no date applies
	 */
	public function compute(SitemapRow $row, int $now): ?string
	{
		$updated = $this->parse($row->updated_at);
		$taken = $this->parse($row->max_taken_at);
		if ($taken !== null && $taken->getTimestamp() > $now) {
			$taken = null;
		}

		$latest = $updated === null || ($taken !== null && $taken->greaterThan($updated)) ? $taken : $updated;

		return $latest?->toW3cString();
	}

	/**
	 * `<lastmod>` of a photo: its last edit (Feature 141, FR-141-09).
	 *
	 * @param string|null $updated_at `photos.updated_at` as stored
	 */
	public function ofPhoto(?string $updated_at): ?string
	{
		return $this->parse($updated_at)?->toW3cString();
	}

	private function parse(?string $value): ?Carbon
	{
		return $value === null ? null : Carbon::parse($value, 'UTC')->startOfSecond();
	}
}
