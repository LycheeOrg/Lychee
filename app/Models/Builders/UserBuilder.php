<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Models\Builders;

use App\Eloquent\FixedQueryBuilder;
use App\Models\User;

/**
 * Specialized query builder for {@link \App\Models\User}.
 *
 * @template TModelClass of User
 *
 * @extends FixedQueryBuilder<TModelClass>
 */
class UserBuilder extends FixedQueryBuilder
{
}