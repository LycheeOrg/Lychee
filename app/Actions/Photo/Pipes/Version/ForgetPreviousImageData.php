<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Photo\Pipes\Version;

use App\Actions\Photo\Versions\ForgetImageData;
use App\DTO\PhotoCreate\VersionDTO;

/**
 * Feature 134 (FR-134-12): faces, NSFW findings and palette of the previous
 * image go once the new version is current; the pipes after this one scan
 * and extract again. The persons of those faces are kept for
 * {@see AnnounceVersion} (FR-134-13).
 */
class ForgetPreviousImageData extends AbstractVersionPipe
{
	public function __construct(
		private readonly ForgetImageData $forget,
	) {
	}

	protected function execute(VersionDTO $state, \Closure $next): VersionDTO
	{
		$state->previous_person_ids = $this->forget->do($state->photo);

		return $next($state);
	}

	protected function getSpanName(): string
	{
		return 'photo.version.forget_previous_image_data';
	}
}
