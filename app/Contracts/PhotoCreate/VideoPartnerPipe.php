<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Contracts\PhotoCreate;

use App\DTO\PhotoCreate\VideoPartnerDTO;

/**
 * Basic definition of a Video Partner pipe.
 */
interface VideoPartnerPipe
{
	/**
	 * @param \Closure(VideoPartnerDTO $state): VideoPartnerDTO $next
	 */
	public function handle(VideoPartnerDTO $state, \Closure $next): VideoPartnerDTO;
}