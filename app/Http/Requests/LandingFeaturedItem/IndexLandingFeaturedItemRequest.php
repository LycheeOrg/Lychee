<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Http\Requests\LandingFeaturedItem;

use App\Http\Requests\AbstractEmptyRequest;
use App\Models\User;
use Illuminate\Support\Facades\Auth;

class IndexLandingFeaturedItemRequest extends AbstractEmptyRequest
{
	public function authorize(): bool
	{
		/** @var User|null $user */
		$user = Auth::user();

		return $user?->may_administrate === true;
	}
}
