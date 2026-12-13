<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Http\Controllers\Gallery;

use App\Actions\Albums\Top;
use App\Http\Resources\Collections\RootAlbumResource;
use App\Http\Resources\GalleryConfigs\RootConfig;
use App\Jobs\CheckTreeState;
use Illuminate\Routing\Controller;

/**
 * Controller responsible for the config.
 */
class AlbumsController extends Controller
{
	/**
	 * Retrieve all the albums at the root.
	 *
	 * @return RootAlbumResource returns the top albums
	 */
	public function get(Top $top): RootAlbumResource
	{
		// On first load, we check the tree state in the background.
		// This ensures that any potential issues are identified and can be addressed
		// without impacting the user's initial experience.
		CheckTreeState::dispatchAfterResponse();

		return RootAlbumResource::fromDTO($top->get(), new RootConfig());
	}
}
