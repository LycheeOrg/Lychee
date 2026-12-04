<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Photo\ResizeOriginal;

use App\Repositories\ConfigManager;
use LycheeVerify\Contract\VerifyInterface;

/**
 * Settings of the auto-resize of originals (Feature 126), read once.
 *
 * The feature is active only with the setting on, a Supporter Edition licence
 * (FR-126-12), `features.v8` (FR-126-14) and at least one non-zero limit.
 */
final readonly class ResizeSettings
{
	public function __construct(
		public bool $enabled,
		public bool $existing_enabled,
		public int $max_long_edge,
		public int $max_short_edge,
		public bool $update_checksum,
	) {
	}

	public static function fromConfig(ConfigManager $config_manager): self
	{
		$entitled = config('features.v8') === true && app(VerifyInterface::class)->check();

		return new self(
			enabled: $entitled && $config_manager->getValueAsBool('auto_resize_original_enabled'),
			existing_enabled: $config_manager->getValueAsBool('auto_resize_original_existing_enabled'),
			max_long_edge: $config_manager->getValueAsInt('auto_resize_original_max_long_edge'),
			max_short_edge: $config_manager->getValueAsInt('auto_resize_original_max_short_edge'),
			update_checksum: $config_manager->getValueAsBool('auto_resize_original_update_checksum'),
		);
	}

	/**
	 * Whether new uploads are resized.
	 */
	public function isActive(): bool
	{
		return $this->enabled && ($this->max_long_edge > 0 || $this->max_short_edge > 0);
	}

	/**
	 * Whether existing photos may be resized (Maintenance and command).
	 */
	public function existingAllowed(): bool
	{
		return $this->isActive() && $this->existing_enabled;
	}
}
