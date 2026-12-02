<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Http\Resources\V3;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Response body of `GET /api/v3/Albums/{album_id}/Photos/placeholders`
 * (Feature 124, FR-124-01, ADR-124-01). Struct-of-Arrays per ADR-0009:
 * `placeholders` is index-aligned to `ids`, both in display order.
 *
 * Only photos with a placeholder are listed. A placeholder is the raw base64
 * of a 16 px webp ({@see \App\Image\PlaceholderEncoder}), without the
 * `data:image/webp;base64,` prefix the client adds.
 */
#[TypeScript()]
class PhotoPlaceholderResource extends Data
{
	/**
	 * @param string[] $ids
	 * @param string[] $placeholders
	 */
	public function __construct(
		public array $ids,
		public array $placeholders,
	) {
	}

	public static function none(): self
	{
		return new self(ids: [], placeholders: []);
	}
}
