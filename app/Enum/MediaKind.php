<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Enum;

use App\Services\Image\FileExtensionService;

/**
 * Feature 134 (FR-134-02, FR-134-20): the media kind a version keeps. The
 * versions of a photo are all images, all videos or all of another kind, so
 * the photo view and the comparison treat them alike (FR-134-15).
 */
enum MediaKind: string
{
	case IMAGE = 'image';
	case VIDEO = 'video';
	/** Neither a supported image nor a supported video: a RAW left unconverted, a PDF, an unknown type. */
	case OTHER = 'other';

	public static function of(?string $mime_type, FileExtensionService $file_extension_service): self
	{
		return match (true) {
			$mime_type === null => self::OTHER,
			$file_extension_service->isSupportedVideoMimeType($mime_type) => self::VIDEO,
			$file_extension_service->isSupportedImageMimeType($mime_type) => self::IMAGE,
			default => self::OTHER,
		};
	}
}
