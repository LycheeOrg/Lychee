<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Photo\Pipes\VideoPartner;

use App\Actions\Photo\LiveVideo;
use App\Assets\Features;
use App\Contracts\PhotoCreate\VideoPartnerPipe;
use App\DTO\PhotoCreate\VideoPartnerDTO;
use App\Enum\StorageDiskType;
use App\Image\StreamStat;

class UpdateLivePartner implements VideoPartnerPipe
{
	public function handle(VideoPartnerDTO $state, \Closure $next): VideoPartnerDTO
	{
		/** @var StreamStat|null $stat */
		$stat = $state->stream_stat;

		// Feature 137, FR-137-04: the video is a size variant of the still, on the disk it was placed on.
		$disk = Features::active('use-s3') ? StorageDiskType::S3 : StorageDiskType::LOCAL;
		resolve(LiveVideo::class)->attach($state->photo, $state->video_path, $disk, $stat->bytes ?? 0, $stat?->checksum);

		return $next($state);
	}
}