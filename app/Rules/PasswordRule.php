<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Rules;

final class PasswordRule extends StringRule
{
	public function __construct(bool $is_nullable)
	{
		parent::__construct($is_nullable, 100);
	}
}
