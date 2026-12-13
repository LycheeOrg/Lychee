<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Actions\Photo;

use App\Services\Archives\Zip31Trait;

final class Archive64 extends BaseArchive
{
	use Zip31Trait;
}
