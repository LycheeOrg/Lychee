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
		// Feature 136, FR-136-06: a RAW found by its own hash before its conversion stays the answer.
		if ($state->duplicate !== null) {
			return $next($state);
		}

		// A convertible RAW that was converted is compared by its own hash and by its conversion's.
		$checksums = [StreamStat::createFromLocalFile($state->source_file)->checksum];
		if ($state->raw_source_file !== null) {
			$checksums[] = StreamStat::createFromLocalFile($state->raw_source_file)->checksum;
		}
		[$state->duplicate, $state->duplicate_is_older_version] = $this->version_checksums->duplicateOf($checksums);

		return $next($state);
	}

	protected function getSpanName(): string
	{
		return 'photo.find_duplicate';
	}
}

