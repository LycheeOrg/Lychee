<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Contracts\Http\Requests;

use App\Http\Resources\Editable\EditableConfigResource;
use Illuminate\Support\Collection;

interface HasEditableConfigs
{
	/**
	 * @var Collection<int,EditableConfigResource>
	 */
	public Collection $editable_configs { get; }
}
