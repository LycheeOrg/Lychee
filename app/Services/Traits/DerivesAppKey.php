<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Services\Traits;

use ParagonIE\ConstantTime\Base64 as ParagonieBase64;

/**
 * The raw bytes of `config('app.key')`, the HMAC key of the temporary-link
 * codes (Feature 056) and of the magic sign-in links (Feature 130).
 */
trait DerivesAppKey
{
	/**
	 * Decodes the `base64:` prefix the same way Laravel's own encrypter does.
	 */
	private function getAppKey(): string
	{
		$key = (string) config('app.key');

		return str_starts_with($key, 'base64:') ? ParagonieBase64::decode(substr($key, 7)) : $key;
	}
}
