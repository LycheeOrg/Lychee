<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Actions\Tag\ListTags;
use App\Http\Requests\Tags\ListTagRequest;
use App\Http\Resources\Tags\TagResource;
use App\Mcp\Support\RequestBridge;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

/**
 * `list_tags`: the tags the user can see, as `GET /api/v2/Tags`.
 */
#[IsReadOnly]
class ListTagsTool extends BaseTool
{
	protected string $name = 'list_tags';

	protected string $description = 'List the tags used on the photos you can see, with their photo counts. Search them with tag:<name>.';

	protected function run(Request $request): ResponseFactory
	{
		RequestBridge::resolve(ListTagRequest::class, []);
		$tags = resolve(ListTags::class)->do()->tags;

		return Response::structured([
			'tags' => $tags->map(fn (TagResource $tag): array => ['id' => $tag->id, 'name' => $tag->name, 'num_photos' => $tag->num_photos])->values()->all(),
		]);
	}
}
