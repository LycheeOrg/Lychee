<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Mcp\Tools;

use App\Actions\Photo\Rename;
use App\Http\Requests\Photo\RenamePhotoRequest;
use App\Mcp\Support\RequestBridge;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\StringType;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

/**
 * `rename_photo`, as `PATCH /api/v2/Photo::rename`.
 */
#[IsDestructive]
#[IsIdempotent]
class RenamePhotoTool extends BaseTool
{
	protected string $name = 'rename_photo';

	protected string $description = 'Change the title of a photo you may edit.';

	/**
	 * @return array<string, StringType>
	 */
	public function schema(JsonSchema $schema): array
	{
		return [
			'photo_id' => $schema->string()->required()->description('Photo id.'),
			'title' => $schema->string()->required()->description('New title.'),
		];
	}

	protected function run(Request $request): ResponseFactory
	{
		$rename_request = RequestBridge::resolve(RenamePhotoRequest::class, $request->all());
		resolve(Rename::class)->do($rename_request->photo, $rename_request->title);

		return Response::structured(['photo_id' => $rename_request->photo->id, 'title' => $rename_request->title]);
	}
}
