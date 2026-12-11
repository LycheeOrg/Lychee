<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Http\Resources\V3;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Response body of `GET /api/v3/Albums/{album_id}/Photos/statistics`
 * (Feature 122, DO-122-02, ADR-122-01): the EXIF counts the album
 * statistics drawer shows, over the album's direct image photos.
 */
#[TypeScript()]
class AlbumExifStatisticsResource extends Data
{
	public function __construct(
		public ExifCountsResource $lens,
		public ExifCountsResource $shutter,
		public ExifCountsResource $aperture,
		public ExifCountsResource $iso,
		public ExifCountsResource $model,
	) {
	}
}
