<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Http\Controllers\Admin\Maintenance;

use App\Http\Requests\Maintenance\MaintenanceRequest;
use App\Http\Resources\Lightroom\LightroomEditsMaintenanceResource;
use App\Jobs\ExtractXmpDataJob;
use App\Models\Photo;
use App\Models\PhotoLightroomEdit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Routing\Controller;

/**
 * Reads the XMP data (Lightroom edit, colour label, optionally rating) of
 * photos imported before Feature 131 (FR-131-12), on every edition.
 *
 * A photo is "checked" once it has a `photo_lightroom_edits` row (D2); a row
 * with a `failure` could not be read and is retried on request (Q-131-11 A).
 */
class LightroomEdits extends Controller
{
	/**
	 * Photos not checked yet, and photos whose file could not be read.
	 */
	public function check(MaintenanceRequest $request): LightroomEditsMaintenanceResource
	{
		return new LightroomEditsMaintenanceResource(
			unchecked: Photo::query()->whereDoesntHave('lightroom_edit')->count(),
			failed: PhotoLightroomEdit::query()->whereNotNull('failure')->count(),
		);
	}

	/**
	 * Checks up to `maintenance_processing_limit` photos not checked yet.
	 */
	public function do(MaintenanceRequest $request): void
	{
		$this->dispatch(Photo::query()->whereDoesntHave('lightroom_edit')->orderBy('id'), $request);
	}

	/**
	 * Reads again up to `maintenance_processing_limit` photos whose file could not be read.
	 */
	public function retry(MaintenanceRequest $request): void
	{
		$this->dispatch(Photo::query()->whereRelation('lightroom_edit', 'failure', '!=', null)->orderBy('id'), $request);
	}

	/**
	 * @param Builder<Photo> $photos
	 */
	private function dispatch(Builder $photos, MaintenanceRequest $request): void
	{
		$limit = $request->configs()->getValueAsInt('maintenance_processing_limit');
		foreach ($photos->limit($limit)->pluck('id') as $photo_id) {
			ExtractXmpDataJob::dispatch($photo_id);
		}
	}
}
