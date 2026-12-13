<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Http\Resources\Lightroom;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Answer of `GET /Maintenance::lightroomEdits` (Feature 131, FR-131-12,
 * Q-131-11 A): photos not checked for XMP data yet, and photos whose file
 * could not be read.
 */
#[TypeScript()]
class LightroomEditsMaintenanceResource extends Data
{
	public function __construct(
		public int $unchecked,
		public int $failed,
	) {
	}
}
