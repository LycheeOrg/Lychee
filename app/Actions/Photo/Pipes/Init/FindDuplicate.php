<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Photo\Pipes\Init;

use App\Actions\Photo\Versions\VersionChecksums;
use App\DTO\PhotoCreate\InitDTO;
use App\Image\StreamStat;
use App\Models\Photo;

/**
 * Look for duplicates of the file in the database.
 *
 * Feature 134 (N6, Q-134-23 A): a file of any version of a photo is a
 * duplicate of that photo. The current files are looked up first; then the
 * hashes kept for older versions (DO-134-09). Trashed photos match nothing.
 */
class FindDuplicate extends AbstractInitPipe
{
	public function __construct(
		private readonly VersionChecksums $version_checksums,
	) {
	}

	/**
	 * {@inheritDoc}
	 */
	protected function execute(InitDTO $state, \Closure $next): InitDTO
	{
		$checksum = StreamStat::createFromLocalFile($state->source_file)->checksum;

		$state->duplicate = Photo::query()
			->where('checksum', '=', $checksum)
			->orWhere('original_checksum', '=', $checksum)
			->orWhere('live_photo_checksum', '=', $checksum)
			->first();

		if ($state->duplicate === null) {
			$state->duplicate = Photo::query()->whereIn('photos.id', $this->version_checksums->photosWith($checksum))->first();
			$state->duplicate_is_older_version = $state->duplicate !== null;
		}

		return $next($state);
	}

	protected function getSpanName(): string
	{
		return 'photo.find_duplicate';
	}
}

