<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Insights\Helpers;

use App\Enum\DeviceCategory;
use App\Http\Resources\Insights\DeviceFocalData;

/**
 * Focal lengths used with one device within one category
 * (Feature 085, FR-085-18). `name` null means unknown.
 */
final class DeviceFocalTally
{
	private readonly Distribution $focal;

	public function __construct(
		private readonly ?string $name,
		private readonly DeviceCategory $category,
	) {
		$this->focal = new Distribution();
	}

	public function add(float $focal): void
	{
		$this->focal->add($focal);
	}

	public function toData(): DeviceFocalData
	{
		$summary = $this->focal->summarise();

		return new DeviceFocalData(
			name: $this->name,
			category: $this->category,
			values: $summary->values,
			counts: $summary->counts,
		);
	}
}
