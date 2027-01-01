<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2027 LycheeOrg.
 */

namespace App\Http\Resources\Models;

use App\Models\ConfigCategory;
use App\Models\Configs;
use App\Services\SiteImages;
use Illuminate\Support\Collection;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript()]
class ConfigCategoryResource extends Data
{
	public string $cat;
	public string $name;
	public string $description;
	/** @var Collection<int,ConfigResource> */
	#[LiteralTypeScriptType('App.Http.Resources.Models.ConfigResource[]')]
	public Collection $configs;
	public int $priority;

	public function __construct(ConfigCategory $c, SiteImages $site_images)
	{
		$this->cat = $c->cat;
		$this->name = $c->name;
		$this->description = $c->description ?? '';
		$this->priority = $c->order;
		$this->configs = $c->configs->map(fn (Configs $config): ConfigResource => new ConfigResource($config, $site_images));
	}
}