<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\DTO;

use App\Models\Album;
use App\Models\PersonAlbum;
use App\Models\TagAlbum;
use App\SmartAlbums\BaseSmartAlbum;
use Illuminate\Support\Collection;

class TopAlbumDTO
{
	/**
	 * Sorting criterion.
	 *
	 * @param Collection<int,BaseSmartAlbum> $smart_albums
	 * @param Collection<int,TagAlbum>       $tag_albums
	 * @param Collection<int,PersonAlbum>    $person_albums
	 * @param Collection<int,Album>          $pinned_albums
	 * @param Collection<int,Album>          $albums
	 * @param Collection<int,Album>|null     $shared_albums
	 */
	public function __construct(
		public Collection $smart_albums,
		public Collection $tag_albums,
		public Collection $person_albums,
		public Collection $pinned_albums,
		public Collection $albums,
		public ?Collection $shared_albums = null,
	) {
	}
}