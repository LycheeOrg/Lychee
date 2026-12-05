<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Photo\ResizeOriginal;

use App\DTO\ImageDimension;
use App\Enum\ResizeSkipReason;
use App\Enum\ResizeStatus;

/**
 * What {@see ResizeOriginal::do()} did with one photo.
 */
final readonly class ResizeOutcome
{
	private function __construct(
		public ResizeStatus $status,
		public ?ResizeSkipReason $reason = null,
		public ?ImageDimension $dimension = null,
		public ?\Throwable $error = null,
	) {
	}

	public static function resized(ImageDimension $dimension): self
	{
		return new self(ResizeStatus::RESIZED, dimension: $dimension);
	}

	public static function skipped(ResizeSkipReason $reason): self
	{
		return new self(ResizeStatus::SKIPPED, reason: $reason);
	}

	public static function failed(\Throwable $error): self
	{
		return new self(ResizeStatus::FAILED, error: $error);
	}
}
