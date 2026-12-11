<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\DTO;

/**
 * Space used by one album, as computed by
 * {@link \App\Actions\Statistics\Spaces::getSpacePerAlbum()} (the album alone) or
 * {@link \App\Actions\Statistics\Spaces::getTotalSpacePerAlbum()} (with its descendants).
 */
final readonly class AlbumSpace
{
	/**
	 * @param string $id    the album id
	 * @param int    $left  the album's `_lft` in the nested set
	 * @param int    $right the album's `_rgt` in the nested set
	 * @param int    $size  bytes used by the size variants
	 */
	public function __construct(
		public string $id,
		public int $left,
		public int $right,
		public int $size,
	) {
	}
}
