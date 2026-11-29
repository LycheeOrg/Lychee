<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Http\Controllers\Admin\Maintenance;

use App\Http\Requests\Maintenance\MaintenanceRequest;
use App\Jobs\ExtractColoursJob;
use App\Models\Photo;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Log;

/**
 * Handles missing palettes for photos.
 */
class MissingPalettes extends Controller
{
	/**
	 * Count photos without a palette.
	 *
	 * @return int
	 */
	public function check(MaintenanceRequest $request): int
	{
		if (!$request->verify()->check() || !$request->configs()->getValueAsBool('enable_colour_extractions')) {
			return 0;
		}

		return Photo::query()
			->where('mime_type', 'like', 'image/%')
			->whereDoesntHave('palette')
			->count();
	}

	/**
	 * Generate missing palettes for photos in chunks.
	 *
	 * @return void
	 */
	public function do(MaintenanceRequest $request): void
	{
		if (!$request->verify()->check() || !$request->configs()->getValueAsBool('enable_colour_extractions')) {
			return;
		}

		$limit = $request->configs()->getValueAsInt('maintenance_processing_limit');
		$photos = Photo::with(['size_variants'])
			->whereDoesntHave('palette')
			->where('mime_type', 'like', 'image/%')
			->orderBy('id')
			->limit($limit)
			->lazyById(100);

		foreach ($photos as $photo) {
			try {
				ExtractColoursJob::dispatch($photo);
				// @codeCoverageIgnoreStart
			} catch (\Exception $e) {
				Log::error('Error extracting colour palette for photo ID ' . $photo->id . ': ' . $e->getMessage());
			}
			// @codeCoverageIgnoreEnd
		}
	}
}
