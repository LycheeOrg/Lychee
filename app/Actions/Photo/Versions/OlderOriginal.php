<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Actions\Photo\Versions;

use App\Enum\SizeVariantType;
use App\Models\SizeVariant;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * Feature 134 (FR-134-16, FR-134-17, Q-134-26): the original naming an older
 * version of a photo.
 *
 * Restore and delete name a version by its original's id, not by its rank:
 * ranks shift when a version is added, restored or deleted, ids do not. Read
 * under the photo's file lock, its `version` is the rank to act on.
 */
final class OlderOriginal
{
	/**
	 * @throws ModelNotFoundException the id names no original of an older version of this photo
	 */
	public static function find(string $photo_id, int $size_variant_id): SizeVariant
	{
		return SizeVariant::allVersions()
			->where('id', '=', $size_variant_id)
			->where('photo_id', '=', $photo_id)
			->where('type', '=', SizeVariantType::ORIGINAL)
			->where('version', '>', SizeVariant::CURRENT_VERSION)
			->firstOrFail();
	}
}
