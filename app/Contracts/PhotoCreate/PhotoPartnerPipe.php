<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Contracts\PhotoCreate;

use App\DTO\PhotoCreate\PhotoPartnerDTO;

/**
 * Basic definition of a Photo Partner pipe.
 */
interface PhotoPartnerPipe
{
	/**
	 * @param \Closure(PhotoPartnerDTO $state): PhotoPartnerDTO $next
	 */
	public function handle(PhotoPartnerDTO $state, \Closure $next): PhotoPartnerDTO;
}