<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Http\Controllers\Admin\Maintenance;

use App\Http\Requests\Maintenance\MaintenanceRequest;
use App\Jobs\ExtractXmpDataJob;
use App\Models\Photo;
use Illuminate\Routing\Controller;

/**
 * Reads the XMP data (Lightroom edit, colour label, optionally rating) of
 * photos imported before Feature 131 (FR-131-12), on every edition.
 *
 * A photo is "checked" once it has a `photo_lightroom_edits` row (D2).
 */
class LightroomEdits extends Controller
{
	/**
	 * Number of photos not checked yet.
	 */
	public function check(MaintenanceRequest $request): int
	{
		return Photo::query()->whereDoesntHave('lightroom_edit')->count();
	}

	/**
	 * Checks up to `maintenance_processing_limit` of them.
	 */
	public function do(MaintenanceRequest $request): void
	{
		$limit = $request->configs()->getValueAsInt('maintenance_processing_limit');
		$photo_ids = Photo::query()
			->whereDoesntHave('lightroom_edit')
			->orderBy('id')
			->limit($limit)
			->pluck('id');

		foreach ($photo_ids as $photo_id) {
			ExtractXmpDataJob::dispatch($photo_id);
		}
	}
}
