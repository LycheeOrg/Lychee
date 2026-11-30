<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Http\Resources\Statistics;

use App\DTO\SizeVariantSpace;
use App\Enum\SizeVariantType;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript()]
class Sizes extends Data
{
	public SizeVariantType $type;
	public string $label;
	public int $size;

	public function __construct(SizeVariantSpace $sizes)
	{
		$this->type = $sizes->type;
		$this->label = $sizes->type->localization();
		$this->size = $sizes->size;
	}

	public static function fromSizeVariantSpace(SizeVariantSpace $sizes): self
	{
		return new self($sizes);
	}
}
