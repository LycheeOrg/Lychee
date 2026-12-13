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
 * Answer of `GET /Albums/{album_id}/{photo_id}/lightroom` (Feature 131,
 * FR-131-10): the edit, `null` when the photo has none or was not checked
 * yet, and whether the user may export it as a preset.
 */
#[TypeScript()]
class LightroomEditResponse extends Data
{
	public function __construct(
		public ?LightroomEditResource $edit,
		public bool $can_export_preset,
	) {
	}
}
