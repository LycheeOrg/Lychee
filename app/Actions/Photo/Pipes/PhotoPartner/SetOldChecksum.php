<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Photo\Pipes\PhotoPartner;

use App\Actions\Photo\Versions\VersionChecksums;
use App\Contracts\PhotoCreate\PhotoPartnerPipe;
use App\DTO\PhotoCreate\PhotoPartnerDTO;

class SetOldChecksum implements PhotoPartnerPipe
{
	public function handle(PhotoPartnerDTO $state, \Closure $next): PhotoPartnerDTO
	{
		// The video was uploaded before its still and its file was moved, not read again:
		// the live variant takes the size and the hash the video had as a photo (Feature 137, FR-137-04).
		$live = $state->photo->size_variants->getLive();
		$old_original = $state->old_video->size_variants->getOriginal();
		if ($live !== null && $old_original !== null) {
			$live->filesize = $old_original->filesize;
			$live->save();
			$hash = $old_original->version_checksum?->checksum;
			if ($hash !== null) {
				resolve(VersionChecksums::class)->record($live, $hash, $hash);
			}
		}

		return $next($state);
	}
}
