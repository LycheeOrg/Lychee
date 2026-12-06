<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Photo\Pipes\Init;

use App\DTO\PhotoCreate\InitDTO;
use App\Exceptions\InvalidPropertyException;
use App\Models\Album;
use App\SmartAlbums\BaseSmartAlbum;
use App\SmartAlbums\HighlightedAlbum;

/**
 * Init album.
 */
class InitParentAlbum extends AbstractInitPipe
{
	/**
	 * {@inheritDoc}
	 *
	 * @throws InvalidPropertyException
	 */
	protected function execute(InitDTO $state, \Closure $next): InitDTO
	{
		if ($state->album === null || $state->album instanceof Album) {
			return $next($state);
		}

		// Feature 129, FR-129-09: highlights live on album rows, so the
		// Highlighted smart album is no upload target.
		if ($state->album instanceof HighlightedAlbum) {
			throw new InvalidPropertyException('Photos cannot be uploaded into the highlighted album: highlight them in a regular album.');
		}

		if ($state->album instanceof BaseSmartAlbum) {
			$state->album = null;

			return $next($state);
		}

		throw new InvalidPropertyException('The given parent album does not support uploading');
	}

	protected function getSpanName(): string
	{
		return 'photo.init_parent_album';
	}
}
