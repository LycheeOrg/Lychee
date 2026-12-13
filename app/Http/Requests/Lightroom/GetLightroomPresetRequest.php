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
 * `GET /Albums/{album_id}/{photo_id}/preset` (Feature 131, FR-131-11): the
 * user may export Lightroom presets in the album (FR-131-08).
 */
class GetLightroomPresetRequest extends AbstractLightroomRequest
{
	protected function ability(): string
	{
		return AlbumPolicy::CAN_EXPORT_LIGHTROOM_PRESET;
	}
}
