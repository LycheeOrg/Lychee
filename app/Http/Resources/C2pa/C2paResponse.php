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
 * Answer of `GET /Albums/{album_id}/{photo_id}/c2pa` (Feature 138,
 * FR-138-11): the verdict on the Content Credentials of the photo and the
 * summary of its manifest, `null` when the photo was not checked yet or
 * could not be.
 */
#[TypeScript()]
class C2paResponse extends Data
{
	public function __construct(
		public ?C2paResource $verdict,
	) {
	}
}
