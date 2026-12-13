<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Enum;

enum NsfwSensitiveAlbumAction: string
{
	case MARK_ALBUM = 'mark_album';
	case NOTHING = 'nothing';
}
