<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Http\Requests\Lightroom;

use App\Policies\AlbumPolicy;

/**
 * `GET /Albums/{album_id}/{photo_id}/lightroom` (Feature 131, FR-131-10):
 * the user may see Lightroom edits in the album (FR-131-07).
 */
class GetLightroomEditRequest extends AbstractLightroomRequest
{
	protected function ability(): string
	{
		return AlbumPolicy::CAN_SEE_LIGHTROOM;
	}
}
