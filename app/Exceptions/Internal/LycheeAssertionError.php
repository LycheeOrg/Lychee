<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Exceptions\Internal;

use App\Contracts\Exceptions\InternalLycheeException;

class LycheeAssertionError extends \AssertionError implements InternalLycheeException
{
	public function __construct(string $msg, ?\Throwable $previous = null)
	{
		parent::__construct($msg, $previous instanceof \Throwable ? $previous->getCode() : 0, $previous);
	}

	public static function createFromUnexpectedException(\Throwable $previous): self
	{
		return new self('Unexpected exception: ' . $previous::class, $previous);
	}
}
