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

/**
 * Whether the original of a photo may be resized (Feature 126, Q-126-05 A).
 *
 * Only reads the photo row and its size variants: whether the original is a
 * symbolic link or an animated PNG or WebP is checked by {@see ResizeOriginal}
 * on the file itself.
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
			default => null,
		};
	}
}
