<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Rules;

use App\Repositories\ConfigManager;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A boolean that may be true only while the boolean config `$config_key` is
 * on; `false` always passes. For example `grants_cull` needs `culling_enabled`
 * (Feature 129, FR-129-21).
 */
final class BooleanRequireConfigRule implements ValidationRule
{
	public function __construct(
		private readonly string $config_key,
		private readonly ConfigManager $config_manager,
	) {
	}

	/**
	 * {@inheritDoc}
	 */
	public function validate(string $attribute, mixed $value, \Closure $fail): void
	{
		if (filter_var($value, FILTER_VALIDATE_BOOLEAN) === false || $this->config_manager->getValueAsBool($this->config_key)) {
			return;
		}

		$fail(':attribute cannot be set while the setting ' . $this->config_key . ' is off.');
	}
}
