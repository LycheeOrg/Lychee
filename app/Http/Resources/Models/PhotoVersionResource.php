<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Http\Resources\Models;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Feature 134 (DO-134-06, FR-134-15): one version of a photo.
 *
 * `size_variant_id` is the id of the version's original: it stays while the
 * version exists, whereas `version` shifts as versions come and go, so
 * restore and delete name the version by it (Q-134-26).
 * Dimensions and size are those of the version's original. `has_raw` tells
 * whether the version holds a RAW of its own. `thumb_url` is the version
 * file route for its thumbnail, null when it has none. `compare_variant` is
 * the file the v8 comparison shows (FR-134-19), null when there is none.
 */
#[TypeScript()]
class PhotoVersionResource extends Data
{
	public function __construct(
		public int $size_variant_id,
		public int $version,
		public bool $is_current,
		public int $width,
		public int $height,
		public int $filesize,
		public bool $has_raw,
		public ?string $thumb_url,
		#[LiteralTypeScriptType("'medium' | 'original' | null")]
		public ?string $compare_variant,
	) {
	}
}
