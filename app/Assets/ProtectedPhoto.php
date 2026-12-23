<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Assets;

use function Safe\preg_match;

/**
 * When a size variant URL must not show the photo's file stem (Feature 121,
 * FR-121-04, ADR-121-02).
 *
 * Every variant of a photo shares one random stem (`<type>/ab/cd/<28 hex>`),
 * so a readable medium or thumb path leads to the original.
 */
final class ProtectedPhoto
{
	/**
	 * `ab/cd/<28 hex>` inside a relative path.
	 */
	private const string STEM_PATTERN = '#(?:^|[/\\\\])([0-9a-f]{2})[/\\\\]([0-9a-f]{2})[/\\\\]([0-9a-f]{28})#i';

	/**
	 * A photo is protected for a viewer without full-photo access, unless it
	 * is a video or has no medium: then the original is its display file and
	 * is sent anyway (the predicate `SizeVariantsResouce` uses to null the
	 * original).
	 */
	public static function isProtected(bool $should_downgrade, bool $is_video, bool $has_medium): bool
	{
		return $should_downgrade && !$is_video && $has_medium;
	}

	/**
	 * Whether the file served for a variant shows the stem of `$short_path`.
	 *
	 * Only a watermarked file made under `watermark_random_path` has a random
	 * path of its own (A.2 X1). A path whose layout is not recognised counts
	 * as showing the stem: deny by default.
	 */
	public static function showsStem(string $served_path, string $short_path): bool
	{
		$served_stem = self::stemOf($served_path);

		return $served_stem === null || $served_stem === self::stemOf($short_path);
	}

	private static function stemOf(string $path): ?string
	{
		$matches = [];
		if (preg_match(self::STEM_PATTERN, $path, $matches) !== 1) {
			return null;
		}

		return strtolower($matches[1] . $matches[2] . $matches[3]);
	}
}
