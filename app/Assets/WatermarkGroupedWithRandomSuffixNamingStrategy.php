<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Assets;

use App\Enum\SizeVariantType;
use App\Exceptions\Internal\LycheeLogicException;
use App\Models\Photo;
use App\Models\SizeVariant;
use App\Repositories\ConfigManager;

/**
 * We extend the SizeVariant naming strategy for watermarks.
 * This allows us to take new random middle paths for the file.
 */
class WatermarkGroupedWithRandomSuffixNamingStrategy extends SizeVariantGroupedWithRandomSuffixNamingStrategy
{
	/**
	 * {@inheritDoc}
	 *
	 * All watermarks are jpeg. We do not bother with other extensions.
	 */
	final protected function generateExtension(SizeVariantType $size_variant): string
	{
		return self::THUMB_EXTENSION;
	}

	/**
	 * Get the middle path from the size variant.
	 *
	 * @param bool $fresh a fresh random middle path whatever `watermark_random_path` says (Feature 140, FR-140-12)
	 */
	public function setFromSizeVariant(SizeVariant $size_variant, bool $fresh = false): void
	{
		$this->extension = self::THUMB_EXTENSION;
		$this->photo = null;

		// We do not support setting a photo, as this is a watermark strategy.
		// Instead, we set the random middle path from the size variant.
		$config_manager = resolve(ConfigManager::class);
		if ($fresh || $config_manager->getValueAsBool('watermark_random_path')) {
			$this->cachedRndMiddlePath = self::createRndMiddlePath();

			return;
		}

		$this->cachedRndMiddlePath = $this->getRndMiddleFromPath(
			$size_variant->getFile()->getRelativePath(),
			$size_variant->type
		) ?? self::createRndMiddlePath();
	}

	/**
	 * {@inheritDoc}
	 *
	 * @throws LycheeLogicException
	 */
	final public function setPhoto(?Photo $photo): void
	{
		throw new LycheeLogicException('WatermarkGroupedWithRandomSuffixNamingStrategy does not support setting a photo. Use the setRndMiddlePath instead.');
	}
}
