<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Http\Controllers\Admin\Maintenance\Model;

use Illuminate\Database\Eloquent\Model;
use Kalnoy\Nestedset\Contracts\Node;
use Kalnoy\Nestedset\NodeTrait;

/**
 * This is necessary to fix the tree of the album model.
 * We do not want to have to deal with the relationships here.
 *
 * @implements Node<Album>
 */
class Album extends Model implements Node
{
	/** @phpstan-use NodeTrait<Album,string> */
	use NodeTrait;
	public $timestamps = false;
}