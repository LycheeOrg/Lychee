<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Diagnostics\Pipes\Checks;

use App\Contracts\DiagnosticPipe;
use App\DTO\DiagnosticData;
use App\Enum\SizeVariantType;
use App\Models\SizeVariant;
use App\Repositories\ConfigManager;
use App\Services\SiteImages;
use Illuminate\Support\Facades\Schema;

/**
 * Check if the watermarker is properly configured and enabled.
 */
readonly class WatermarkerEnabledCheck implements DiagnosticPipe
{
	public function __construct(
		private ConfigManager $config_manager,
		private SiteImages $site_images,
	) {
	}

	/**
	 * {@inheritDoc}
	 */
	public function handle(array &$data, \Closure $next): array
	{
		if (!Schema::hasTable('configs') || !Schema::hasTable('size_variants')) {
			return $next($data);
		}

		if (!$this->config_manager->getValueAsBool('watermark_enabled')) {
			return $next($data);
		}

		$this->validateImagick($data);
		// The watermark is looked up through the current-version scope (Feature 134): skipped until
		// `size_variants.version` is migrated, which the migration check reports.
		if (Schema::hasColumn('size_variants', 'version')) {
			$this->validatePhotoId($data);
		}

		return $next($data);
	}

	/**
	 * Validate that Imagick is available and loaded..
	 *
	 * @param DiagnosticData[] &$data
	 */
	private function validateImagick(array &$data): void
	{
		$is_imagick_loaded = extension_loaded('imagick');
		if (!$this->config_manager->getValueAsBool('imagick')) {
			$data[] = DiagnosticData::warn(
				'Watermarker: imagick is not enabled in your settings. Watermarking step will be skipped.',
				self::class,
				$is_imagick_loaded ? [] : ['Imagick is not available on your php install. Make sure the extension is loaded.']
			);

			return;
		}

		if (!$is_imagick_loaded) {
			$data[] = DiagnosticData::warn(
				'Watermarker: php imagick extension is not loaded. Watermarking step will be skipped.',
				self::class,
				[]
			);
		}
	}

	/**
	 * Validate if the PhotoId provided is correct.
	 *
	 * @param DiagnosticData[] &$data
	 */
	private function validatePhotoId(array &$data): void
	{
		$watermark_photo_id = $this->config_manager->getValueAsString('watermark_photo_id');
		if ($watermark_photo_id === '') {
			$data[] = DiagnosticData::warn(
				'Watermarker: photo_id is not provided. Watermarking step will be skipped.',
				self::class,
				[]
			);

			return;
		}

		// Feature 146 (FR-146-06): a site image marker names a file, not a photo.
		if (str_starts_with($watermark_photo_id, SiteImages::MARKER_PREFIX)) {
			if ($this->site_images->file($watermark_photo_id)?->exists() !== true) {
				$data[] = DiagnosticData::error(
					'Watermarker: the site image provided does not exist. Watermarking step will be skipped.',
					self::class,
					[]
				);
			}

			return;
		}

		$watermark = SizeVariant::query()
			->where('photo_id', '=', $watermark_photo_id)
			->where('type', '=', SizeVariantType::ORIGINAL->value)
			->whereHas('photo')
			->first();
		if ($watermark === null) {
			// If no watermark is found, we cannot watermark
			$data[] = DiagnosticData::error(
				'Watermarker: the photo_id provided does not match any photo. Watermarking step will be skipped.',
				self::class,
				[]
			);
		}
	}
}
