<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\DTO;

use App\Image\Files\BaseMediaFile;
use App\Image\Files\FlysystemFile;

readonly class ZippablePhoto
{
	public function __construct(
		public string $file_name,
		public FlysystemFile|BaseMediaFile $file,
		public ?string $title,
		public ?\DateTimeInterface $last_modification_date_time,
	) {
	}
}