<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Photo\Pipes\Version;

use App\DTO\PhotoCreate\VersionDTO;
use App\Events\PhotoSaved;

/**
 * Feature 134 (FR-134-13): every album holding the photo flushes its photo
 * listings and recomputes its covers and size statistics, the previous dates
 * telling the timeline which bucket the photo left.
 */
class AnnounceVersion extends AbstractVersionPipe
{
	protected function execute(VersionDTO $state, \Closure $next): VersionDTO
	{
		PhotoSaved::dispatch([$state->photo->id], $state->previous_dates);

		return $next($state);
	}

	protected function getSpanName(): string
	{
		return 'photo.version.announce';
	}
}
