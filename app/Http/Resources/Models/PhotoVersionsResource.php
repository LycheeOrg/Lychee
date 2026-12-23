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
 * Feature 134 (DO-134-06, API-134-01): the versions of a photo, current first.
 */
#[TypeScript()]
class PhotoVersionsResource extends Data
{
	/**
	 * @param PhotoVersionResource[] $versions
	 */
	public function __construct(
		public string $photo_id,
		/** Whether the reader may upload a file as a new version (FR-134-20). */
		public bool $can_upload,
		#[LiteralTypeScriptType('App.Http.Resources.Models.PhotoVersionResource[]')]
		public array $versions,
	) {
	}
}
