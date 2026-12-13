<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Exceptions\Internal;

class MissingValueException extends LycheeDomainException
{
	public function __construct(string $parameter_name)
	{
		parent::__construct('Value for "' . $parameter_name . '" must not be empty');
	}
}
