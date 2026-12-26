<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Enum;

/**
 * Feature 140 (FR-140-06, FR-140-09, ADR-140-01): the watermark tone of a
 * photo (`photos.watermark_tone`). `AUTO` follows the brightness under the
 * watermark; `LIGHT` and `DARK` force that watermark.
 */
enum WatermarkTone: string
{
	case AUTO = 'auto';
	case LIGHT = 'light';
	case DARK = 'dark';

	/**
	 * Picks the watermark of a photo; never returns `AUTO`.
	 *
	 * The closure measures the mean luma (0 … 100) under the watermark, or
	 * returns null when that failed. It is only called for an `AUTO` photo
	 * while the light/dark choice is active.
	 *
	 * @param \Closure(): ?float $measure_luma
	 */
	public static function choose(WatermarkTone $photo_tone, bool $auto_color, bool $has_dark_watermark, int $threshold, \Closure $measure_luma): self
	{
		return match (true) {
			!$auto_color || !$has_dark_watermark => self::LIGHT,
			$photo_tone !== self::AUTO => $photo_tone,
			($measure_luma() ?? -1.0) > $threshold => self::DARK,
			default => self::LIGHT,
		};
	}
}
