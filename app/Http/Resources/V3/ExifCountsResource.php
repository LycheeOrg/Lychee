<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Http\Resources\V3;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Counts of one EXIF field over an album's photos (Feature 122, DO-122-01).
 * Struct-of-Arrays per ADR-0009: `counts[i]` is the number of photos whose
 * value displays as `keys[i]`, ordered by count descending, then key in natural order.
 */
#[TypeScript()]
class ExifCountsResource extends Data
{
	/**
	 * @param string[] $keys
	 * @param int[]    $counts
	 */
	public function __construct(
		public array $keys,
		public array $counts,
	) {
	}

	/**
	 * PHP turns numeric string keys (`"2"`, `"100"`) into integers, hence
	 * the casts back to string.
	 *
	 * @param array<int|string,int> $counts_by_key
	 */
	public static function fromCounts(array $counts_by_key): self
	{
		uksort($counts_by_key, function (int|string $a, int|string $b) use ($counts_by_key): int {
			$by_count = $counts_by_key[$b] <=> $counts_by_key[$a];

			return $by_count !== 0 ? $by_count : strnatcmp(strval($a), strval($b));
		});

		return new self(array_map(fn (int|string $key): string => strval($key), array_keys($counts_by_key)), array_values($counts_by_key));
	}
}
