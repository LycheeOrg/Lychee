<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Actions\Photo\Versions;

use App\Services\Image\FileExtensionService;

/**
 * Feature 134 (FR-134-02, FR-134-20): the media kind a version keeps. The
 * versions of a photo are all images, all videos or all of another kind, so
 * the photo view and the comparison treat them alike (FR-134-15).
 */
readonly class MediaKind
{
	public const string IMAGE = 'image';
	public const string VIDEO = 'video';
	public const string OTHER = 'other';

	public function __construct(
		private FileExtensionService $file_extension_service,
	) {
	}

	/**
	 * @return self::IMAGE|self::VIDEO|self::OTHER
	 */
	public function of(?string $mime_type): string
	{
		return match (true) {
			$mime_type === null => self::OTHER,
			$this->file_extension_service->isSupportedVideoMimeType($mime_type) => self::VIDEO,
			$this->file_extension_service->isSupportedImageMimeType($mime_type) => self::IMAGE,
			default => self::OTHER,
		};
	}
}
