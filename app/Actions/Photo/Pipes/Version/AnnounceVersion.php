<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Photo\Pipes\Version;

use App\DTO\PhotoCreate\VersionDTO;
use App\Events\PhotoPersonsChanged;
use App\Events\PhotoSaved;
use App\Events\PhotoVersionChanged;

/**
 * Feature 134 (FR-134-13): every album holding the photo flushes its photo
 * listings and recomputes its covers and size statistics, the previous dates
 * telling the timeline which bucket the photo left.
 *
 * `PhotoSaved` reaches the regular albums and the Timeline bucket only: the
 * smart and tag albums are told by {@see PhotoVersionChanged}, and the person
 * albums the photo left with the faces of the replaced image by
 * {@see PhotoPersonsChanged}.
 */
class AnnounceVersion extends AbstractVersionPipe
{
	protected function execute(VersionDTO $state, \Closure $next): VersionDTO
	{
		PhotoSaved::dispatch([$state->photo->id], $state->previous_dates);
		PhotoVersionChanged::dispatch([$state->photo->id]);
		PhotoPersonsChanged::dispatchIf($state->previous_person_ids !== [], [$state->photo->id], $state->previous_person_ids);

		return $next($state);
	}

	protected function getSpanName(): string
	{
		return 'photo.version.announce';
	}
}
