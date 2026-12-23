<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Mcp\Tools;

use App\Actions\Photo\MoveOrDuplicate;
use App\Http\Requests\Photo\MovePhotosRequest;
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
 * `move_photos`, as `POST /api/v2/Photo::move`.
 */
#[IsDestructive]
#[IsIdempotent]
class MovePhotosTool extends BaseTool
{
	protected string $name = 'move_photos';

	protected string $description = 'Move photos from one album to another. The photos leave from_id (null: unsorted) and go to album_id (null: unsorted).';

	/**
	 * @return array<string, Type>
	 */
	public function schema(JsonSchema $schema): array
	{
		return [
			'photo_ids' => $schema->array()->items($schema->string())->min(1)->required()->description('Photo ids.'),
			'from_id' => $schema->string()->nullable()->description('Album the photos leave. Omit or null for unsorted photos.'),
			'album_id' => $schema->string()->nullable()->description('Target album. Omit or null to make the photos unsorted.'),
		];
	}

	protected function run(Request $request): ResponseFactory
	{
		$move_request = RequestBridge::resolve(MovePhotosRequest::class, [
			'photo_ids' => $request->get('photo_ids'),
			'from_id' => $request->get('from_id'),
			'album_id' => $request->get('album_id'),
		]);
		resolve(MoveOrDuplicate::class)->do(
			photos: $move_request->photos,
			from_album: $move_request->from_album,
			to_album: $move_request->album,
		);

		return Response::structured([
			'photo_ids' => $move_request->photos->map(fn (Photo $photo): string => $photo->id)->values()->all(),
			'album_id' => $move_request->album?->id,
		]);
	}
}
