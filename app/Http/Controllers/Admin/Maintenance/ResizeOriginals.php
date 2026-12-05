<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Http\Controllers\Admin\Maintenance;

use App\Actions\Photo\ResizeOriginal\OversizedOriginalsQuery;
use App\Actions\Photo\ResizeOriginal\ResizeSettings;
use App\Http\Requests\Maintenance\MaintenanceRequest;
use App\Jobs\ResizeOriginalJob;
use App\Models\Photo;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Log;

/**
 * Resizes the existing originals above the auto-resize limits
 * (Feature 126, FR-126-08). Needs the auto-resize setting, the
 * "apply to existing pictures" setting, a Supporter Edition licence and v8.
 */
class ResizeOriginals extends Controller
{
	/**
	 * Number of originals that would be resized.
	 */
	public function check(MaintenanceRequest $request, OversizedOriginalsQuery $oversized): int
	{
		$settings = ResizeSettings::fromConfig($request->configs());
		if (!$settings->existingAllowed()) {
			return 0;
		}

		return $oversized->query($settings)->count();
	}

	/**
	 * Queues the resize of up to `maintenance_processing_limit` originals.
	 */
	public function do(MaintenanceRequest $request, OversizedOriginalsQuery $oversized): void
	{
		$settings = ResizeSettings::fromConfig($request->configs());
		if (!$settings->existingAllowed()) {
			return;
		}

		$limit = $request->configs()->getValueAsInt('maintenance_processing_limit');
		foreach ($oversized->query($settings)->limit($limit)->cursor() as $photo) {
			self::dispatch($photo);
		}
	}

	private static function dispatch(Photo $photo): void
	{
		try {
			ResizeOriginalJob::dispatch($photo);
			// @codeCoverageIgnoreStart
		} catch (\Exception $e) {
			Log::error('Error dispatching the resize of the original of photo ' . $photo->id . ': ' . $e->getMessage());
		}
		// @codeCoverageIgnoreEnd
	}
}
