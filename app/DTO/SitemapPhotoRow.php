<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\DTO;

/**
 * A photo listed in the sitemap, as read and cached by
 * {@see \App\Actions\Sitemap\ListSitemapPhotos} (Feature 141, DO-141-01).
 *
 * The image fields name the file of the photo's image. They are null when no
 * image may be listed. The URL is built per request.
 */
final readonly class SitemapPhotoRow
{
	/**
	 * @param string      $id         photo ID
	 * @param string      $album_key  slug or ID of the album the photo is listed under
	 * @param string|null $updated_at `photos.updated_at` as stored (UTC)
	 * @param string|null $image_path path of the image on its disk
	 * @param string|null $image_disk storage disk of the image
	 * @param int|null    $image_type `SizeVariantType` value of the image
	 */
	public function __construct(
		public string $id,
		public string $album_key,
		public ?string $updated_at,
		public ?string $image_path = null,
		public ?string $image_disk = null,
		public ?int $image_type = null,
	) {
	}
}
