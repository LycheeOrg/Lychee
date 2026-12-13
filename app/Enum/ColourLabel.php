<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Enum;

/**
 * Colour label of a photo within one album (`photo_album.colour_label`).
 *
 * `NULL` in the column means no label (Feature 129, FR-129-03).
 */
enum ColourLabel: string
{
	case RED = 'red';
	case YELLOW = 'yellow';
	case GREEN = 'green';
	case BLUE = 'blue';
}
