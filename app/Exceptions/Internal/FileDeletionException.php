<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Exceptions\Internal;

class FileDeletionException extends LycheeDomainException
{
	public function __construct(string $storage, string $path)
	{
		parent::__construct(sprintf('Storage::delete (%s) failed: %s', $storage, $path));
	}
}
