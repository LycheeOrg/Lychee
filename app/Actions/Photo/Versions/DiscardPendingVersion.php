<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Photo\Versions;

use App\Actions\SizeVariant\Delete;
use App\Models\SizeVariant;

/**
 * Feature 134 (FR-134-05, ADR-134-01): deletes a photo's pending set, rows
 * and files.
 *
 * Called under the photo's file lock: before a new pending set is written
 * (the rows are leftovers of an interrupted upload) and when a new version
 * fails before it is made current.
 */
class DiscardPendingVersion
{
	public function do(string $photo_id): void
	{
		/** @var int[] $ids */
		$ids = SizeVariant::allVersions()
			->where('photo_id', '=', $photo_id)
			->where('version', '=', SizeVariant::PENDING_VERSION)
			->pluck('id')
			->all();

		new Delete()->do($ids);
	}
}
