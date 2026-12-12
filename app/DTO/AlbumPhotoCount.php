<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\DTO;

/**
 * Number of photos of one album, as computed by
 * {@link \App\Actions\Statistics\Spaces::getPhotoCountPerAlbum()} (the album alone) or
 * {@link \App\Actions\Statistics\Spaces::getTotalPhotoCountPerAlbum()} (with its descendants).
 */
final readonly class AlbumPhotoCount
{
	/**
	 * @param string $id              the album id
	 * @param string $username        the name of the album owner
	 * @param string $title           the album title
	 * @param bool   $is_nsfw         whether the album itself is marked NSFW
	 * @param int    $left            the album's `_lft` in the nested set
	 * @param int    $right           the album's `_rgt` in the nested set
	 * @param int    $num_photos      number of photos
	 * @param int    $num_descendants number of sub-albums at any depth
	 */
	public function __construct(
		public string $id,
		public string $username,
		public string $title,
		public bool $is_nsfw,
		public int $left,
		public int $right,
		public int $num_photos,
		public int $num_descendants,
	) {
	}
}
