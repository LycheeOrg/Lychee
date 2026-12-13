<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Image;

use App\Repositories\ConfigManager;

/**
 * MIME types of originals the active image handler can re-encode in their
 * own format (Feature 126, Q-126-05 A).
 *
 * GD (always available as fallback) writes JPEG, PNG and WebP. AVIF, HEIC/HEIF
 * and JPEG XL need Imagick with the matching coder. GIF is left out on purpose:
 * a resize keeps a single frame of an animation. Animated PNG and WebP files
 * share these MIME types: {@see \App\Actions\Photo\ResizeOriginal\ResizeOriginal}
 * tells them from their header.
 */
readonly class ResizableFormats
{
	private const array ALWAYS = ['image/jpeg', 'image/png', 'image/webp'];

	/**
	 * Imagick coder name => MIME types written by it.
	 */
	private const array IMAGICK = [
		'AVIF' => ['image/avif'],
		'HEIC' => ['image/heic', 'image/heif'],
		'JXL' => ['image/jxl'],
	];

	public function __construct(
		private ConfigManager $config_manager,
	) {
	}

	/**
	 * @return list<string>
	 */
	public function mimeTypes(): array
	{
		$mime_types = self::ALWAYS;
		if (!$this->config_manager->hasImagick()) {
			return $mime_types;
		}

		foreach (self::IMAGICK as $coder => $coder_mime_types) {
			if (\Imagick::queryFormats($coder) !== []) {
				$mime_types = [...$mime_types, ...$coder_mime_types];
			}
		}

		return $mime_types;
	}
}
