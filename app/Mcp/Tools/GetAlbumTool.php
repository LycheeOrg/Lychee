<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Mcp\Tools;

use App\Contracts\Http\Requests\RequestAttribute;
use App\Http\Controllers\Gallery\AlbumListing\AlbumChildrenController;
use App\Http\Controllers\Gallery\AlbumListing\PhotoChildrenController;
use App\Http\Requests\Album\GetAlbumChildrenDataRequest;
use App\Http\Requests\Photo\GetPhotoBucketsRequest;
use App\Http\Requests\Photo\GetPhotoRatiosRequest;
use App\Mcp\Support\Paging;
use App\Mcp\Support\Present;
use App\Mcp\Support\RequestBridge;
use App\Models\Extensions\BaseAlbum;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Support\Facades\Auth;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

/**
 * `get_album`: one album with its sub-albums, its photo buckets and its
 * first photos (or one whole bucket), as v8 loads it from
 * `GET /api/v3/Albums/{album_id}`, `/Photos/buckets` and `/Photos`.
 */
#[IsReadOnly]
class GetAlbumTool extends BaseTool
{
	protected string $name = 'get_album';

	protected string $description = 'Read an album (regular, tag, person or smart album id): its sub-albums (paginated), its photos grouped in date buckets (id, label such as "June 2024", count) and its first photos. Pass a bucket_id to get every photo of that bucket instead of the first photos.';

	/**
	 * @return array<string, Type>
	 */
	public function schema(JsonSchema $schema): array
	{
		return [
			'album_id' => $schema->string()->required()->description('Album id, or a smart album id such as "unsorted" or "highlighted".'),
			'page' => $schema->integer()->min(1)->description('Page of the sub-album list, 1-based. Default 1.'),
			'bucket_id' => $schema->string()->description('A bucket_id from the "buckets" of a previous get_album call on this album.'),
		];
	}

	protected function run(Request $request): ResponseFactory
	{
		$values = $request->validate([
			'album_id' => ['required', 'string'],
			'page' => ['sometimes', 'integer', 'min:1'],
			'bucket_id' => ['sometimes', 'string'],
		]);
		$album_input = [RequestAttribute::ALBUM_ID_ATTRIBUTE => $values['album_id']];
		$bucket_id = $values['bucket_id'] ?? null;
		$photos_controller = resolve(PhotoChildrenController::class);

		// Validates the id, loads the album (smart albums included) and checks access.
		$buckets_request = RequestBridge::resolve(GetPhotoBucketsRequest::class, $album_input);
		$album = $buckets_request->album;
		$configs = $buckets_request->configs();
		$per_page = $configs->getValueAsInt('photos_per_page');

		$children = $album instanceof BaseAlbum
			? Present::albums(resolve(AlbumChildrenController::class)->index(RequestBridge::resolve(GetAlbumChildrenDataRequest::class, $album_input)), Auth::id())
			: [];
		[$albums, $albums_page] = Paging::slice($children, intval($values['page'] ?? 1), $configs->getValueAsInt('albums_per_page'));

		// One extra row tells whether the album has more than the first photos.
		$ratios_input = $bucket_id === null
			? [...$album_input, RequestAttribute::LIMIT_ATTRIBUTE => $per_page + 1]
			: [...$album_input, RequestAttribute::BUCKET_IDS_ATTRIBUTE => [$bucket_id]];
		$photos = Present::photos($photos_controller->index(RequestBridge::resolve(GetPhotoRatiosRequest::class, $ratios_input)));
		$is_truncated = $bucket_id === null && count($photos) > $per_page;

		return Response::structured([
			'album' => Present::albumHead($album, Auth::id()),
			'albums' => $albums,
			'albums_page' => $albums_page,
			'buckets' => Present::buckets($photos_controller->buckets($buckets_request)),
			'photos' => $is_truncated ? array_slice($photos, 0, $per_page) : $photos,
			'photos_truncated' => $is_truncated,
		]);
	}
}
