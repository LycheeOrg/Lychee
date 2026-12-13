<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Enum;

/**
 * Enum ThumbAlbumSubtitleType.
 *
 * The kind of info displayed under the title in the thumb.
 */
enum ThumbAlbumSubtitleType: string
{
	case DISABLED = 'disabled';
	case DESCRIPTION = 'description';
	case TAKEDATE = 'takedate';
	case CREATION = 'creation';
	case OLDSTYLE = 'oldstyle';
	case NUM_PHOTOS = 'num_photos';
	case NUM_ALBUMS = 'num_albums';
	case NUM_PHOTOS_ALBUMS = 'num_photos_albums';
}