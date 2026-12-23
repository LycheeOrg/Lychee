<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Mcp\Tools;

use App\Actions\Photo\SetDescription;
use App\Http\Requests\Photo\SetPhotoDescriptionRequest;
use App\Mcp\Support\RequestBridge;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\StringType;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

/**
 * `set_photo_description`, with the edit right of `PATCH /api/v2/Photo`.
 */
#[IsDestructive]
#[IsIdempotent]
class SetPhotoDescriptionTool extends BaseTool
{
	protected string $name = 'set_photo_description';

	protected string $description = 'Set or clear (null) the description of a photo you may edit.';

	/**
	 * @return array<string, StringType>
	 */
	public function schema(JsonSchema $schema): array
	{
		return [
			'photo_id' => $schema->string()->required()->description('Photo id.'),
			'description' => $schema->string()->nullable()->required()->description('New description, or null to clear it.'),
		];
	}

	protected function run(Request $request): ResponseFactory
	{
		$description_request = RequestBridge::resolve(SetPhotoDescriptionRequest::class, $request->all());
		resolve(SetDescription::class)->do($description_request->photo, $description_request->description);

		return Response::structured(['photo_id' => $description_request->photo->id, 'description' => $description_request->description]);
	}
}
