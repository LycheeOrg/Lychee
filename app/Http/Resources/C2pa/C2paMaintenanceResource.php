<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Http\Resources\C2pa;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Answer of `GET /Maintenance::c2pa` (Feature 138, FR-138-16): photos whose
 * Content Credentials were never checked, photos whose file could not be
 * checked, and whether the validator is available at all.
 */
#[TypeScript()]
class C2paMaintenanceResource extends Data
{
	public function __construct(
		public int $unchecked,
		public int $failed,
		public bool $is_available,
	) {
	}
}
