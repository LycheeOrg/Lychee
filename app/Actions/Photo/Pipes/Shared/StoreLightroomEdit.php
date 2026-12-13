<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Actions\Photo\Pipes\Shared;

use App\Actions\Photo\XmpData\SaveLightroomEdit;
use App\Contracts\PhotoCreate\SharedPipe;
use App\DTO\PhotoCreate\DuplicateDTO;
use App\DTO\PhotoCreate\StandaloneDTO;
use App\Events\PhotoSaved;
use Illuminate\Support\Facades\Log;

/**
 * Stores the Lightroom develop settings of the imported file (Feature 132,
 * FR-132-02), on every edition and whatever the settings (G1, D8).
 *
 * Must run after the first save, the row referencing the photo, and before
 * `SetParent`, which announces the photo: a listing cached on that
 * announcement already sees the edit (`has_lightroom_edits`, FR-132-18). A
 * failure is logged and never costs the photo (NFR-132-01). A duplicate
 * resync that gives the photo an edit, or takes it away, refreshes the cached
 * photo tiers itself: it may stop before `SetParent`.
 */
readonly class StoreLightroomEdit implements SharedPipe
{
	public function __construct(
		private SaveLightroomEdit $save_lightroom_edit,
	) {
	}

	public function handle(DuplicateDTO|StandaloneDTO $state, \Closure $next): DuplicateDTO|StandaloneDTO
	{
		if ($state->exif_info === null) {
			return $next($state);
		}

		try {
			$has_edit_changed = $this->save_lightroom_edit->do($state->getPhoto(), $state->exif_info->lightroom_settings);
			PhotoSaved::dispatchIf($has_edit_changed && $state instanceof DuplicateDTO, [$state->getPhoto()->id]);
		} catch (\Throwable $e) {
			Log::warning('XMP data could not be imported', [
				'photo_id' => $state->getPhoto()->id,
				'step' => 'edit',
				'exception' => $e::class,
				'message' => $e->getMessage(),
			]);
		}

		return $next($state);
	}
}
