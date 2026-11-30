<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Mcp\Tools;

use App\Http\Controllers\Gallery\PhotoController;
use App\Http\Requests\Photo\GetPhotoAlbumsRequest;
use App\Http\Resources\Models\PhotoAlbumResource;
use App\Http\Resources\Models\PhotoResource;
use App\Mcp\Support\Present;
use App\Mcp\Support\RequestBridge;
use App\Models\Photo;
use App\Policies\PhotoPolicy;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Gate;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

/**
 * `get_photo`: a photo's metadata and size variant URLs, for users who may
 * see it (`GetPhotoAlbumsRequest`, `PhotoPolicy::CAN_SEE`).
 */
#[IsReadOnly]
class GetPhotoTool extends BaseTool
{
	protected string $name = 'get_photo';

	protected string $description = 'Read a photo: title, description, dates, tags, rating, license, location, EXIF, the albums it is in, and the URLs of its sizes (no original when you lack full-photo access).';

	public function schema(JsonSchema $schema): array
	{
		return [
			'photo_id' => $schema->string()->required()->description('Photo id.'),
		];
	}

	protected function run(Request $request): ResponseFactory
	{
		$photo_request = RequestBridge::resolve(GetPhotoAlbumsRequest::class, ['photo_id' => $request->get('photo_id')]);
		$albums = resolve(PhotoController::class)->albums($photo_request)
			->map(fn (PhotoAlbumResource $album): array => ['id' => $album->id, 'title' => $album->title])
			->all();

		/** @var Photo $photo */
		$photo = $photo_request->photo();
		$photo->load(['size_variants', 'tags', 'palette', 'statistics', 'rating']);
		$resource = new PhotoResource(
			photo: $photo,
			album_id: null,
			should_downgrade_size_variants: !Gate::check(PhotoPolicy::CAN_ACCESS_FULL_PHOTO, [Photo::class, $photo]),
		);

		return Response::structured(Present::photoDetail($resource, $albums));
	}
}
