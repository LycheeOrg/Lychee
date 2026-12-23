<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Models\Scopes;

use App\Models\SizeVariant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Database\Query\Builder as BaseBuilder;

/**
 * Feature 134 (FR-134-06, DO-134-03, ADR-134-01): only the current version
 * of a photo's size variants.
 *
 * Registered on {@see SizeVariant}, so every model read and every eager load
 * of `Photo::size_variants` sees version 0. Raw `size_variants` joins that
 * list or serve photos call {@see self::only()} with their version column.
 * Readers that need every version (delete, cleanup, storage figures, orders,
 * the version routes) start from {@see SizeVariant::allVersions}.
 *
 * @implements Scope<SizeVariant>
 */
class CurrentVersionScope implements Scope
{
	/**
	 * @param Builder<covariant SizeVariant> $builder
	 * @param SizeVariant                    $model
	 */
	public function apply(Builder $builder, Model $model): void
	{
		self::only($builder->getQuery(), $model->qualifyColumn('version'));
	}

	/**
	 * Adds `$version_column = 0`. Works on a join clause too.
	 *
	 * @template T of BaseBuilder
	 *
	 * @param T      $query
	 * @param string $version_column qualified version column, e.g. `sv_original.version`
	 *
	 * @return T
	 */
	public static function only(BaseBuilder $query, string $version_column): BaseBuilder
	{
		return $query->where($version_column, '=', SizeVariant::CURRENT_VERSION);
	}
}
