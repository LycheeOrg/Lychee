<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Mcp\Tools;

use App\Actions\Photo\SetHighlighted;
use App\Http\Requests\Photo\SetPhotosHighlightedRequest;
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
 * `set_photo_highlighted`, as `POST /api/v2/Photo::highlight`.
 */
#[IsDestructive]
#[IsIdempotent]
class SetPhotoHighlightedTool extends BaseTool
{
	protected string $name = 'set_photo_highlighted';

	protected string $description = 'Highlight photos in one album (they also appear in the "highlighted" smart album) or remove the highlight. The highlight belongs to that album only.';

	/**
	 * @return array<string, Type>
	 */
	public function schema(JsonSchema $schema): array
	{
		return [
			'album_id' => $schema->string()->required()->description('Regular album the photos are in; the highlight applies to that album only.'),
			'photo_ids' => $schema->array()->items($schema->string())->min(1)->required()->description('Photo ids.'),
			'is_highlighted' => $schema->boolean()->required()->description('true to highlight, false to remove the highlight.'),
		];
	}

	protected function run(Request $request): ResponseFactory
	{
		$highlight_request = RequestBridge::resolve(SetPhotosHighlightedRequest::class, $request->all());
		resolve(SetHighlighted::class)->do($highlight_request->photos, $highlight_request->album, $highlight_request->is_highlighted);

		return Response::structured([
			'album_id' => $highlight_request->album->id,
			'photo_ids' => $highlight_request->photos->map(fn (Photo $photo): string => $photo->id)->values()->all(),
			'is_highlighted' => $highlight_request->is_highlighted,
		]);
	}
}
