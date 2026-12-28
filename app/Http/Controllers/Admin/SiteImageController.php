<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Http\Controllers\Admin;

use App\Http\Requests\Settings\UploadSiteImageRequest;
use App\Http\Resources\Models\SiteImageResource;
use App\Services\SiteImages;
use Illuminate\Routing\Controller;

/**
 * Uploads of site images (Feature 146). The upload changes no setting: the editor saves the returned marker.
 */
class SiteImageController extends Controller
{
	public function upload(UploadSiteImageRequest $request, SiteImages $site_images): SiteImageResource
	{
		$value = $site_images->store($request->file);

		return new SiteImageResource($value, $site_images->url($value));
	}
}
