<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Http\Controllers\Gallery;

use App\Actions\Photo\C2pa\C2paVerdictOfPhoto;
use App\Http\Requests\C2pa\GetC2paRequest;
use App\Http\Resources\C2pa\C2paResource;
use App\Http\Resources\C2pa\C2paResponse;
use Illuminate\Routing\Controller;

/**
 * Content Credentials (C2PA) of a photo, for the v8 photo view (Feature 138).
 */
class C2paController extends Controller
{
	/**
	 * The verdict on the photo's Content Credentials, that of its current
	 * file (D17), and a summary of its manifest (FR-138-11).
	 */
	public function show(GetC2paRequest $request, C2paVerdictOfPhoto $verdicts): C2paResponse
	{
		return new C2paResponse(
			verdict: C2paResource::fromModel($verdicts->of($request->photo_id)),
		);
	}
}
