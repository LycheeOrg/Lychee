<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Photo\ResizeOriginal;

use App\Enum\ResizeSkipReason;
use App\Image\ResizableFormats;
use App\Models\Photo;
use App\Models\SizeVariant;
use Illuminate\Support\Facades\DB;

/**
 * Whether the original of a photo may be resized (Feature 126, Q-126-05 A).
 *
 * Reads the photo row, its size variants and the order items: whether the
 * original is a symbolic link or an animated PNG or WebP is checked by
 * {@see ResizeOriginal} on the file itself.
 */
class Eligibility
{
	public function __construct(
		private readonly ResizableFormats $formats,
	) {
	}

	/**
	 * @return ResizeSkipReason|null null when the original may be resized
	 */
	public function check(Photo $photo): ?ResizeSkipReason
	{
		return match (true) {
			$photo->isVideo() => ResizeSkipReason::VIDEO,
			$photo->isRaw() => ResizeSkipReason::RAW,
			$photo->mime_type === 'image/gif' => ResizeSkipReason::GIF,
			$photo->is_360 === true => ResizeSkipReason::PANORAMA_360,
			!in_array($photo->mime_type, $this->formats->mimeTypes(), true) => ResizeSkipReason::UNSUPPORTED_FORMAT,
			$photo->size_variants->getOriginal() === null => ResizeSkipReason::NO_ORIGINAL,
			self::isSold($photo->size_variants->getOriginal()) => ResizeSkipReason::SOLD,
			default => null,
		};
	}

	/**
	 * An order item references the original: resizing it would change what
	 * its buyer downloads (Q-126-13 A, same rule as the delete of Feature 112).
	 */
	private static function isSold(SizeVariant $original): bool
	{
		return DB::table('order_items')->where('size_variant_id', '=', $original->id)->exists();
	}
}
