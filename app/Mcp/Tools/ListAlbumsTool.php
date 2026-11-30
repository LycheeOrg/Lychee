<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Mcp\Tools;

use App\Contracts\Http\Requests\RequestAttribute;
use App\Enum\AlbumListingScope;
use App\Http\Controllers\Gallery\AlbumListing\AlbumPersonController;
use App\Http\Controllers\Gallery\AlbumListing\AlbumPinnedController;
use App\Http\Controllers\Gallery\AlbumListing\AlbumRootController;
use App\Http\Controllers\Gallery\AlbumListing\AlbumSmartController;
use App\Http\Controllers\Gallery\AlbumListing\AlbumTagController;
use App\Http\Requests\Album\GetAlbumCategoryRequest;
use App\Http\Requests\Album\GetScopedAlbumsRequest;
use App\Mcp\Support\Paging;
use App\Mcp\Support\Present;
use App\Mcp\Support\RequestBridge;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Auth;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

/**
 * `list_albums`: the gallery's top level, as v8 loads it from
 * `GET /api/v3/Albums/smart`, `/tags`, `/pinned`, `/persons` and `/root`.
 */
#[IsReadOnly]
class ListAlbumsTool extends BaseTool
{
	protected string $name = 'list_albums';

	protected string $description = 'List the top level of the gallery: smart albums, tag albums, person albums, pinned albums, then your own albums followed by the albums shared with you (paginated).';

	public function schema(JsonSchema $schema): array
	{
		return [
			'page' => $schema->integer()->min(1)->description('Page of the albums list, 1-based. Default 1.'),
		];
	}

	protected function run(Request $request): ResponseFactory
	{
		$values = $request->validate(['page' => ['sometimes', 'integer', 'min:1']]);
		$user_id = Auth::id();

		$category = RequestBridge::resolve(GetAlbumCategoryRequest::class, []);
		$own = RequestBridge::resolve(GetScopedAlbumsRequest::class, [RequestAttribute::SCOPE_ATTRIBUTE => AlbumListingScope::OWN->value]);
		$shared = RequestBridge::resolve(GetScopedAlbumsRequest::class, [RequestAttribute::SCOPE_ATTRIBUTE => AlbumListingScope::SHARED->value]);

		$root = resolve(AlbumRootController::class);
		$pinned = resolve(AlbumPinnedController::class);
		$persons = resolve(AlbumPersonController::class);

		[$albums, $page] = Paging::slice(
			[...Present::albums($root->index($own), $user_id), ...Present::albums($root->index($shared), $user_id)],
			intval($values['page'] ?? 1),
			$category->configs()->getValueAsInt('albums_per_page'),
		);

		return Response::structured([
			'smart_albums' => Present::categoryAlbums(resolve(AlbumSmartController::class)->smart($category)),
			'tag_albums' => Present::categoryAlbums(resolve(AlbumTagController::class)->tags($category)),
			'person_albums' => [...Present::categoryAlbums($persons->persons($own)), ...Present::categoryAlbums($persons->persons($shared))],
			'pinned_albums' => [...Present::categoryAlbums($pinned->pinned($own)), ...Present::categoryAlbums($pinned->pinned($shared))],
			'albums' => $albums,
			...$page,
		]);
	}
}
