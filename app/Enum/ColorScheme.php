<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2027 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Enum;

/**
 * Feature 145 (FR-145-01, ADR-145-01): the colour scheme of the gallery
 * (config `color_scheme`). `SYSTEM` follows the device of each visitor.
 */
enum ColorScheme: string
{
	case LIGHT = 'light';
	case DARK = 'dark';
	case SYSTEM = 'system';
}
