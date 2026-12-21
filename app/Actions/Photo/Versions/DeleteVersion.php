<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Photo\Versions;

use App\Actions\Photo\PhotoFileLock;
use App\Actions\SizeVariant\Delete;
use App\Events\PhotoSaved;
use App\Models\Photo;
use App\Models\SizeVariant;
use App\Services\Telemetry\TraceService;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * Feature 134 (FR-134-17, API-134-04, TE-134-04): deletes an older version
 * of a photo.
 *
 * Its rows and files go, sold variants being kept for their buyer, detached
 * (Feature 112); the versions above it move down by one. The current version
 * is never deleted this way: deleting the photo does that.
 *
 * The version is named by its original's id ({@see OlderOriginal}), its rank
 * read under the lock: a stale list or a repeated request deletes nothing
 * else (Q-134-26).
 */
class DeleteVersion
{
	public function __construct(
		private readonly VersionShifter $shifter,
		private readonly TraceService $trace,
	) {
	}

	/**
	 * @param int $size_variant_id the id of the version's original
	 *
	 * @throws ModelNotFoundException the id names no original of an older version of the photo
	 * @throws LockTimeoutException   the files of the photo are being changed
	 */
	public function do(Photo $photo, int $size_variant_id): void
	{
		$this->trace->traceMethod('photo.delete_version', function () use ($photo, $size_variant_id): void {
			resolve(PhotoFileLock::class)->hold($photo->id, function () use ($photo, $size_variant_id): void {
				$version = OlderOriginal::find($photo->id, $size_variant_id)->version;
				/** @var int[] $ids */
				$ids = SizeVariant::allVersions()
					->where('photo_id', '=', $photo->id)
					->where('version', '=', $version)
					->pluck('id')
					->all();

				new Delete()->do($ids);
				$this->shifter->closeGap($photo->id, $version);
			});

			// The album size statistics drop.
			PhotoSaved::dispatch([$photo->id]);
		});
	}
}
