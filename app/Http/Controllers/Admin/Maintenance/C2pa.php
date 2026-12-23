<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Http\Controllers\Admin\Maintenance;

use App\Actions\Photo\C2pa\C2paBackfillCandidates;
use App\Enum\C2paCheckMode;
use App\Http\Requests\Maintenance\MaintenanceRequest;
use App\Http\Resources\C2pa\C2paMaintenanceResource;
use App\Jobs\ValidateC2paJob;
use App\Metadata\C2pa\C2paValidator;
use Illuminate\Routing\Controller;

/**
 * Validates the Content Credentials of photos imported before Feature 138,
 * or while the validator was not available (FR-138-16).
 *
 * A photo is "checked" once it has a `photo_c2pa` row (D4); a row with a
 * `failure` could not be checked and is retried on request. The candidates
 * are {@see C2paBackfillCandidates}, shared with `lychee:validate_c2pa`
 * (FR-138-18).
 */
class C2pa extends Controller
{
	public function __construct(
		private readonly C2paBackfillCandidates $candidates,
		private readonly C2paValidator $validator,
	) {
	}

	/**
	 * Photos not checked yet, photos whose file could not be checked, and
	 * whether anything can be checked.
	 */
	public function check(MaintenanceRequest $request): C2paMaintenanceResource
	{
		return new C2paMaintenanceResource(
			unchecked: $this->candidates->unchecked()->count(),
			failed: $this->candidates->failed()->count(),
			is_available: $this->validator->isAvailable(),
		);
	}

	/**
	 * Checks up to `maintenance_processing_limit` photos not checked yet.
	 */
	public function do(MaintenanceRequest $request): void
	{
		$this->dispatch($request, C2paCheckMode::UNCHECKED);
	}

	/**
	 * Checks again up to `maintenance_processing_limit` photos whose file
	 * could not be checked, those tried least recently first.
	 */
	public function retry(MaintenanceRequest $request): void
	{
		$this->dispatch($request, C2paCheckMode::FAILED);
	}

	private function dispatch(MaintenanceRequest $request, C2paCheckMode $mode): void
	{
		// Without the validator the jobs would do nothing.
		if (!$this->validator->isAvailable()) {
			return;
		}

		$limit = $request->configs()->getValueAsInt('maintenance_processing_limit');
		// One file per photo (D16).
		foreach ($this->candidates->next($mode, $limit) as $size_variant_id) {
			ValidateC2paJob::dispatch($size_variant_id, $mode);
		}
	}
}
