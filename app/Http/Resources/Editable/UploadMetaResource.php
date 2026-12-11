<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Http\Resources\Editable;

use App\Enum\FileStatus;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript()]
class UploadMetaResource extends Data
{
	public function __construct(
		public string $file_name,
		public ?string $extension,
		public ?string $uuid_name,
		public FileStatus $stage,
		public int $chunk_number,
		public int $total_chunks,
		public ?string $expected_id = null,
		public ?string $title = null,
		public ?string $description = null,
	) {
	}
}
