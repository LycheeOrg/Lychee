<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Http\Resources\Models;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * An uploaded site image (Feature 146).
 */
#[TypeScript()]
class SiteImageResource extends Data
{
	/**
	 * @param string $value the marker `site:<name>` to put into a site image setting
	 * @param string $url   the URL of the file
	 */
	public function __construct(
		public string $value,
		public string $url,
	) {
	}
}
