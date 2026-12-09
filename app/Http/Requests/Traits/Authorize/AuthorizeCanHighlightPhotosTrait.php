<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Http\Requests\Traits\Authorize;

use App\Contracts\Models\AbstractAlbum;
use App\Policies\AlbumPolicy;
use Illuminate\Support\Facades\Gate;

/**
 * Determines if the user may highlight photos in the request's album
 * (Feature 129, FR-129-07: edit or `grants_highlight` on the album).
 */
trait AuthorizeCanHighlightPhotosTrait
{
	/**
	 * {@inheritDoc}
	 */
	public function authorize(): bool
	{
		return Gate::check(AlbumPolicy::CAN_HIGHLIGHT, [AbstractAlbum::class, $this->album]);
	}
}
