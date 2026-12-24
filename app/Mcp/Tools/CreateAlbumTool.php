<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Mcp\Tools;

use App\Actions\Album\Create;
use App\Exceptions\UnauthenticatedException;
use App\Http\Requests\Album\AddAlbumRequest;
use App\Mcp\Support\RequestBridge;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\StringType;
use Illuminate\Support\Facades\Auth;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

/**
 * `create_album`, as `POST /api/v2/Album`.
 */
#[IsDestructive(false)]
class CreateAlbumTool extends BaseTool
{
	protected string $name = 'create_album';

	protected string $description = 'Create an album at the top level, or inside an album you may edit. Returns the new album id.';

	/**
	 * @return array<string, StringType>
	 */
	public function schema(JsonSchema $schema): array
	{
		return [
			'title' => $schema->string()->required()->description('Album title.'),
			'parent_id' => $schema->string()->nullable()->description('Parent album id. Omit or null for a top-level album.'),
		];
	}

	protected function run(Request $request): ResponseFactory
	{
		$add_request = RequestBridge::resolve(AddAlbumRequest::class, [
			'title' => $request->get('title'),
			'parent_id' => $request->get('parent_id'),
		]);
		$owner_id = Auth::id() ?? throw new UnauthenticatedException();
		$album = new Create($owner_id)->create($add_request->title, $add_request->parent_album);

		return Response::structured(['album_id' => $album->id, 'title' => $album->title, 'parent_id' => $album->parent_id]);
	}
}
