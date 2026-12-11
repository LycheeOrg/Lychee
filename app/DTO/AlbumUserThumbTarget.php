<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\DTO;

/**
 * An album whose cached thumbs (`album_user_thumbs`) must be recomputed, as
 * resolved by {@link \App\Actions\Album\AlbumUserThumbTargets}.
 */
final class AlbumUserThumbTarget
{
	/**
	 * @param string $kind     one of the `KIND_*` constants of {@link \App\Jobs\RecomputeAlbumUserThumbsJob}
	 * @param string $album_id the album id, or the smart album type for a smart album
	 */
	public function __construct(
		public readonly string $kind,
		public readonly string $album_id,
	) {
	}

	/**
	 * Identity of the target, so each one is resolved at most once.
	 */
	public function key(): string
	{
		return $this->kind . '|' . $this->album_id;
	}
}
