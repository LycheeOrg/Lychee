<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Mcp\Tools;

use App\Http\Controllers\AiVision\PeopleListController;
use App\Http\Requests\Person\GetPeopleListRequest;
use App\Mcp\Support\RequestBridge;
use App\Repositories\ConfigManager;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

/**
 * `list_people`: named people found by AI Vision, as `GET /api/v3/People`.
 * Listed only when face recognition is on (FR-125-09).
 */
#[IsReadOnly]
class ListPeopleTool extends BaseTool
{
	protected string $name = 'list_people';

	protected string $description = 'List the people recognised in the photos you can see, with their face counts. Their person albums appear in list_albums.';

	public function shouldRegister(ConfigManager $configs): bool
	{
		return config('features.ai-vision') === true &&
			config('features.v8') === true &&
			$configs->getValueAsBool('ai_vision_enabled') &&
			$configs->getValueAsBool('ai_vision_face_enabled');
	}

	protected function run(Request $request): ResponseFactory
	{
		$people_request = RequestBridge::resolve(GetPeopleListRequest::class, []);
		$people = resolve(PeopleListController::class)->index($people_request);

		$result = [];
		foreach ($people->ids as $index => $id) {
			$result[] = ['id' => $id, 'name' => $people->names[$index], 'face_count' => $people->face_counts[$index]];
		}

		return Response::structured(['people' => $result]);
	}
}
