<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Actions\Album;

use App\Services\Archives\Zip21Trait;

final class Archive32 extends BaseArchive
{
	use Zip21Trait;
}
