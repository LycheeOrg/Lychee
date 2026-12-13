<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Enum;

enum FileStatus: string
{
	case UPLOADING = 'uploading';
	case PROCESSING = 'processing';
	case READY = 'ready';
	case SKIPPED = 'skipped';
	case DONE = 'done';
	case ERROR = 'error';
}
