<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Actions\Photo\Pipes\Shared;

use App\Actions\Photo\XmpData\ApplyXmpMapping;
use App\Contracts\PhotoCreate\SharedPipe;
use App\DTO\PhotoCreate\DuplicateDTO;
use App\DTO\PhotoCreate\StandaloneDTO;
use App\Models\Album;
use App\Repositories\ConfigManager;
use Illuminate\Support\Facades\Log;

/**
 * Applies the XMP rating and colour label of the imported file (Feature 131,
 * FR-131-03, FR-131-04), on every edition, behind `xmp_import_rating` and
 * `xmp_import_colour_label`.
 *
 * The reject and the label go on the upload album's `photo_album` row: only
 * a regular album has one. Must run after `SetParent`. A failure is logged
 * and never costs the photo (NFR-131-01).
 */
readonly class ApplyXmpData implements SharedPipe
{
	public function __construct(
		private ConfigManager $config_manager,
		private ApplyXmpMapping $apply_xmp_mapping,
	) {
	}

	public function handle(DuplicateDTO|StandaloneDTO $state, \Closure $next): DuplicateDTO|StandaloneDTO
	{
		$is_xmp_import_rating_enabled = $this->config_manager->getValueAsBool('xmp_import_rating');
		$is_xmp_import_colour_label_enabled = $this->config_manager->getValueAsBool('xmp_import_colour_label');
		if ($state->exif_info === null || !($is_xmp_import_rating_enabled || $is_xmp_import_colour_label_enabled)) {
			return $next($state);
		}

		try {
			$this->apply_xmp_mapping->do(
				$state->getPhoto(),
				$state->exif_info->xmp_rating,
				$state->exif_info->xmp_label,
				$state->album instanceof Album ? [$state->album->id] : [],
				map_rating: $is_xmp_import_rating_enabled,
				map_label: $is_xmp_import_colour_label_enabled,
			);
		} catch (\Throwable $e) {
			Log::warning('XMP data could not be imported', [
				'photo_id' => $state->getPhoto()->id,
				'step' => 'mapping',
				'exception' => $e::class,
				'message' => $e->getMessage(),
			]);
		}

		return $next($state);
	}
}
