<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Models\Builders;

use App\Eloquent\FixedQueryBuilder;
use App\Models\SizeVariant;

/**
 * Specialized query builder for {@link \App\Models\SizeVariant}.
 *
 * @template TModelClass of SizeVariant
 *
 * @extends FixedQueryBuilder<TModelClass>
 */
class SizeVariantBuilder extends FixedQueryBuilder
{
	/**
	 * Only size variants of images.
	 *
	 * `lychee:generate_thumbs` and the maintenance page generate size variants
	 * for images only, so the checks counting what they can generate must
	 * leave videos out.
	 *
	 * @return $this
	 */
	public function whereIsImage(): static
	{
		return $this->whereRelation('photo', 'mime_type', 'like', 'image/%');
	}
}