<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Http\Resources\Oauth;

use App\Enum\OauthProvidersType;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript()]
class OauthRegistrationData extends Data
{
	public function __construct(
		public OauthProvidersType $provider_type,
		public bool $is_enabled,
		public string $registration_route,
	) {
	}
}