<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Image;

use App\DTO\ImageDimension;

/**
 * Target size of an original under the long and short edge limits
 * of Feature 126 (FR-126-02).
 *
 * Both limits apply together; a limit of 0 means no limit on that edge.
 * The image is never upscaled and keeps its aspect ratio.
 */
final class ResizeTarget
{
	/**
	 * @param ImageDimension $dim            current size of the original
	 * @param int            $max_long_edge  maximum length of the longest side, 0 = no limit
	 * @param int            $max_short_edge maximum length of the shortest side, 0 = no limit
	 *
	 * @return ImageDimension|null the new size, or null when the image already fits
	 */
	public static function compute(ImageDimension $dim, int $max_long_edge, int $max_short_edge): ?ImageDimension
	{
		$long = max($dim->width, $dim->height);
		$short = min($dim->width, $dim->height);
		$factor = min(self::ratio($max_long_edge, $long), self::ratio($max_short_edge, $short));

		if ($factor >= 1.0) {
			return null;
		}

		return new ImageDimension(
			max(1, (int) round($dim->width * $factor)),
			max(1, (int) round($dim->height * $factor)),
		);
	}

	/**
	 * Scale factor one limit asks for: 1 when there is no limit or nothing to measure.
	 */
	private static function ratio(int $limit, int $side): float
	{
		return ($limit > 0 && $side > 0) ? min(1.0, $limit / $side) : 1.0;
	}
}
