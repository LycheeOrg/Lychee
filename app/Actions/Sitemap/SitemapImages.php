<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Sitemap;

use App\DTO\SitemapPhotoRow;
use App\Enum\SizeVariantType;
use App\Repositories\ConfigManager;
use App\Services\UrlGenerator;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use League\Flysystem\AwsS3V3\AwsS3V3Adapter;

/**
 * Image URLs of the sitemap (Feature 141, FR-141-06 … FR-141-08, ADR-141-01).
 *
 * Only plain, stable URLs: nothing encrypted, signed or expiring. Whether the
 * photo may have an image at all is decided by {@see ListSitemapPhotos}.
 */
final readonly class SitemapImages
{
	public function __construct(
		private ConfigManager $config_manager,
		private UrlGenerator $url_generator,
	) {
	}

	/**
	 * Images are asked for, and the instance serves them under stable URLs.
	 */
	public function isEnabled(): bool
	{
		return $this->config_manager->getValueAsBool('sitemap_images') &&
			!$this->config_manager->getValueAsBool('secure_image_link_enabled') &&
			!$this->config_manager->getValueAsBool('temporary_image_link_enabled');
	}

	/**
	 * Guests get the watermarked file of an image that has one. Never depends
	 * on who asks for the sitemap.
	 */
	public function isWatermarked(): bool
	{
		return $this->config_manager->getValueAsBool('watermark_enabled') &&
			$this->config_manager->getValueAsBool('watermark_public');
	}

	/**
	 * Absolute URL of the image, or null without an image or on a private
	 * bucket, whose URLs expire. Only call it while {@see self::isEnabled()}.
	 */
	public function url(SitemapPhotoRow $row): ?string
	{
		if ($row->image_path === null || $row->image_disk === null || $row->image_type === null) {
			return null;
		}

		/** @disregard P1013 */
		$is_s3 = Storage::disk($row->image_disk)->getAdapter() instanceof AwsS3V3Adapter;
		if ($is_s3 && config('filesystems.disks.s3.visibility', 'private') !== 'public') {
			return null;
		}

		return URL::to($this->url_generator->pathToUrl($row->image_path, $row->image_disk, SizeVariantType::from($row->image_type)));
	}
}
