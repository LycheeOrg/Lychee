<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Exceptions\Internal;

class TimelineGranularityException extends LycheeLogicException
{
	public function __construct(?string $msg = null)
	{
		parent::__construct($msg ?? 'Invalid granularity for timeline');
	}
}
