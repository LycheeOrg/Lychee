<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Mcp\Tools;

use App\Actions\Photo\SetTags;
use App\Http\Requests\Photo\SetPhotosTagsRequest;
use App\Mcp\Support\RequestBridge;
use App\Models\Photo;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

/**
 * `set_photo_tags`, as `PATCH /api/v2/Photo::tags`.
 */
#[IsDestructive]
#[IsIdempotent]
class SetPhotoTagsTool extends BaseTool
{
	protected string $name = 'set_photo_tags';

	protected string $description = 'Add tags to photos you may edit, or replace their tags when shall_override is true (an empty list with shall_override removes all tags).';

	/**
	 * @return array<string, Type>
	 */
	public function schema(JsonSchema $schema): array
	{
		return [
			'photo_ids' => $schema->array()->items($schema->string())->min(1)->required()->description('Photo ids.'),
			'tags' => $schema->array()->items($schema->string())->required()->description('Tag names. Missing tags are created.'),
			'shall_override' => $schema->boolean()->required()->description("true: replace the photos' tags; false: add to them."),
		];
	}

	protected function run(Request $request): ResponseFactory
	{
		$tags_request = RequestBridge::resolve(SetPhotosTagsRequest::class, $request->all());
		resolve(SetTags::class)->do($tags_request->photos, $tags_request->tags, $tags_request->shall_override);

		return Response::structured([
			'photo_ids' => $tags_request->photos->map(fn (Photo $photo): string => $photo->id)->values()->all(),
			'tags' => $tags_request->tags,
			'shall_override' => $tags_request->shall_override,
		]);
	}
}
