<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\SizeVariant;

use App\Constants\QueryLimits;
use App\Enum\StorageDiskType;
use Illuminate\Support\Facades\DB;

/**
 * Feature 136 (FR-136-09, ADR-136-01): a file a size variant named is
 * deleted only when no size variant row names it any more. Photos made by
 * older Lychee versions can have rows naming the same files.
 *
 * Callers ask once their own row is deleted or names another file, so their
 * own row never keeps the file.
 */
class UnnamedPaths
{
	/**
	 * The paths on this disk that no size variant row names, as its file or
	 * as its watermarked copy: of any photo, of any version, a sold row
	 * detached from its photo included. Two queries per chunk of paths
	 * (NFR-136-02).
	 *
	 * @param string[] $paths
	 *
	 * @return list<string> the paths, once each, without the empty ones
	 */
	public function of(StorageDiskType $disk, array $paths): array
	{
		$paths = array_values(array_unique(array_filter($paths, fn (string $path): bool => $path !== '')));
		$named = [];
		foreach (array_chunk($paths, QueryLimits::ID_CHUNK_SIZE) as $chunk) {
			// Named as the file of a row.
			array_push($named, ...DB::table('size_variants')
				->where('storage_disk', '=', $disk->value)
				->whereIn('short_path', $chunk)
				->pluck('short_path')
				->all());
			// Named as the watermarked copy of a row.
			array_push($named, ...DB::table('size_variants')
				->where('storage_disk', '=', $disk->value)
				->whereIn('short_path_watermarked', $chunk)
				->pluck('short_path_watermarked')
				->all());
		}

		return array_values(array_diff($paths, $named));
	}
}
