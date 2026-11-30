<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Mcp\Tools;

use App\Actions\Photo\MoveOrDuplicate;
use App\Http\Requests\Photo\CopyPhotosRequest;
use App\Mcp\Support\RequestBridge;
use App\Models\Photo;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

/**
 * `copy_photos`, as `POST /api/v2/Photo::copy`.
 */
#[IsDestructive(false)]
class CopyPhotosTool extends BaseTool
{
	protected string $name = 'copy_photos';

	protected string $description = 'Copy photos into an album (null: unsorted). The originals stay where they are.';

	public function schema(JsonSchema $schema): array
	{
		return [
			'photo_ids' => $schema->array()->items($schema->string())->min(1)->required()->description('Photo ids.'),
			'album_id' => $schema->string()->nullable()->description('Target album. Omit or null for unsorted.'),
		];
	}

	protected function run(Request $request): ResponseFactory
	{
		$copy_request = RequestBridge::resolve(CopyPhotosRequest::class, [
			'photo_ids' => $request->get('photo_ids'),
			'album_id' => $request->get('album_id'),
		]);
		resolve(MoveOrDuplicate::class)->do($copy_request->photos(), $copy_request->album(), $copy_request->album());

		return Response::structured([
			'photo_ids' => $copy_request->photos()->map(fn (Photo $photo): string => $photo->id)->values()->all(),
			'album_id' => $copy_request->album()?->id,
		]);
	}
}
