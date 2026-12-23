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
use Illuminate\JsonSchema\Types\Type;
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

	protected string $description = 'Copy photos into an album. The originals stay where they are.';

	/**
	 * @return array<string, Type>
	 */
	public function schema(JsonSchema $schema): array
	{
		return [
			'photo_ids' => $schema->array()->items($schema->string())->min(1)->required()->description('Photo ids.'),
			'album_id' => $schema->string()->required()->description('Target album.'),
			'from_id' => $schema->string()->nullable()->description('Album the photos are copied from, when known: highlights, pick/reject and colour labels you may see there come along.'),
		];
	}

	protected function run(Request $request): ResponseFactory
	{
		// The REST route accepts a null album and then copies nothing: a
		// copy keeps the original links, so "unsorted" is not a target.
		$values = $request->validate(['album_id' => ['required', 'string']]);
		$copy_request = RequestBridge::resolve(CopyPhotosRequest::class, [
			'photo_ids' => $request->get('photo_ids'),
			'album_id' => $values['album_id'],
			...($request->get('from_id') !== null ? ['from_id' => $request->get('from_id')] : []),
		]);
		resolve(MoveOrDuplicate::class)->do($copy_request->photos, $copy_request->album, $copy_request->album, $copy_request->copy_source);

		return Response::structured([
			'photo_ids' => $copy_request->photos->map(fn (Photo $photo): string => $photo->id)->values()->all(),
			'album_id' => $copy_request->album?->id,
		]);
	}
}
