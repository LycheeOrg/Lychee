<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Diagnostics\Pipes\Checks;

use App\Contracts\DiagnosticPipe;
use App\DTO\DiagnosticData;
use App\Enum\SizeVariantFormat;
use App\Image\Handlers\GdHandler;
use App\Repositories\ConfigManager;
use Illuminate\Support\Facades\Schema;

/**
 * Verify that GD support the correct images extensions.
 */
class GDSupportCheck implements DiagnosticPipe
{
	public const LOSSLESS_WEBP_UNSUPPORTED = 'Lossless WebP may be requested (compression_quality = 0 with size_variant_format = webp, or original for WebP uploads) but this PHP gd build cannot encode it (libgd < 2.3.3). Such uploads will fail: set compression_quality to 1-100 or enable Imagick.';

	public function __construct(
		private readonly ConfigManager $config_manager,
	) {
	}

	/**
	 * {@inheritDoc}
	 */
	public function handle(array &$data, \Closure $next): array
	{
		if (function_exists('gd_info')) {
			$gd_version = gd_info();
			if (!$gd_version['JPEG Support']) {
				// @codeCoverageIgnoreStart
				$data[] = DiagnosticData::error('PHP gd extension without jpeg support', self::class);
				// @codeCoverageIgnoreEnd
			}
			if (!$gd_version['PNG Support']) {
				// @codeCoverageIgnoreStart
				$data[] = DiagnosticData::error('PHP gd extension without png support', self::class);
				// @codeCoverageIgnoreEnd
			}
			if (
				!$gd_version['GIF Read Support'] ||
				!$gd_version['GIF Create Support']
			) {
				// @codeCoverageIgnoreStart
				$data[] = DiagnosticData::error('PHP gd extension without full gif support', self::class);
				// @codeCoverageIgnoreEnd
			}
			if (!$gd_version['WebP Support']) {
				// @codeCoverageIgnoreStart
				$data[] = DiagnosticData::error('PHP gd extension without WebP support', self::class);
				// @codeCoverageIgnoreEnd
			}
			if ($this->isLosslessWebpUnsupported()) {
				$data[] = DiagnosticData::warn(self::LOSSLESS_WEBP_UNSUPPORTED, self::class);
			}
		}

		return $next($data);
	}

	/**
	 * Lossless WebP may be requested for GD-generated size variants, but GD cannot encode it.
	 * `original` counts too: small/medium of a WebP upload keep the `.webp` extension.
	 */
	private function isLosslessWebpUnsupported(): bool
	{
		// Do not crash if config does not exists.
		if (!Schema::hasTable('configs')) {
			return false;
		}

		$webp_targets = [SizeVariantFormat::WEBP->value, SizeVariantFormat::ORIGINAL->value];

		return !$this->config_manager->hasImagick() &&
			in_array($this->config_manager->getValueAsString('size_variant_format'), $webp_targets, true) &&
			$this->config_manager->getValueAsInt('compression_quality') === 0 &&
			!$this->supportsLosslessWebp();
	}

	protected function supportsLosslessWebp(): bool
	{
		return GdHandler::supportsLosslessWebp();
	}
}
