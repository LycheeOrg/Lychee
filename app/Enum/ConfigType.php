<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Enum;

/**
 * Enum ConfigType.
 *
 * The most important type possibilities.
 */
enum ConfigType: string
{
	case INT = 'int';
	case POSTIIVE = 'positive';
	case STRING = 'string';
	case STRING_REQ = 'string_required';
	case FILE_SIZE = 'string_file_size';
	case BOOL = '0|1';
	case TERNARY = '0|1|2';
	case DISABLED = '';
	case COLOR = 'color';
	case ADMIN_USER = 'admin_user';
	case LICENSE = 'license';
	case MAP_PROVIDER = 'map_provider';
	case CURRENCY = 'currency';
	case PASSWORD = 'password';
	case SITE_IMAGE = 'site_image';
}