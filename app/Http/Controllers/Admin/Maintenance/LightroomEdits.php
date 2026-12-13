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
use Illuminate\Support\Collection;

/**
 * Reads the XMP data (Lightroom edit, colour label, optionally rating) of
 * photos imported before Feature 132 (FR-132-12), on every edition.
 *
 * A photo is "checked" once it has a `photo_lightroom_edits` row (D2); a row
 * with a `failure` could not be read and is retried on request (Q-132-11 A).
 * Photos in the trash are left out, as everywhere else.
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
			failed: self::failed()->count(),
		);
	}

	/**
	 * Checks up to `maintenance_processing_limit` photos not checked yet.
	 */
	public function do(MaintenanceRequest $request): void
	{
		self::dispatch(Photo::query()->whereDoesntHave('lightroom_edit')->orderBy('id')->limit(self::limit($request))->pluck('id'));
	}

	/**
	 * Reads again up to `maintenance_processing_limit` photos whose file could
	 * not be read, those tried least recently first: each try stamps the row,
	 * so photos that keep failing never hold back the others.
	 */
	public function retry(MaintenanceRequest $request): void
	{
		self::dispatch(self::failed()->orderBy('updated_at')->orderBy('photo_id')->limit(self::limit($request))->pluck('photo_id'));
	}

	/**
	 * The rows of photos out of the trash whose file could not be read.
	 *
	 * @return Builder<PhotoLightroomEdit>
	 */
	private static function failed(): Builder
	{
		return PhotoLightroomEdit::query()->whereNotNull('failure')->whereHas('photo');
	}

	private static function limit(MaintenanceRequest $request): int
	{
		return $request->configs()->getValueAsInt('maintenance_processing_limit');
	}

	/**
	 * @param Collection<int,string> $photo_ids
	 */
	private static function dispatch(Collection $photo_ids): void
	{
		foreach ($photo_ids as $photo_id) {
			ExtractXmpDataJob::dispatch($photo_id);
		}
	}
}
