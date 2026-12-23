<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Mcp\Tools;

use App\Contracts\Http\Requests\RequestAttribute;
use App\Http\Controllers\Gallery\SearchListingController;
use App\Http\Requests\Search\GetSearchV3Request;
use App\Mcp\Support\Present;
use App\Mcp\Support\RequestBridge;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\StringType;
use Illuminate\Support\Facades\Auth;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

/**
 * `search`: photos and albums matching a query, as v8 loads them from
 * `GET /api/v3/Search/albums` and `/Search/Photos`.
 */
#[IsReadOnly]
class SearchTool extends BaseTool
{
	protected string $name = 'search';

	protected string $description = 'Search photos and albums with the gallery search syntax (see the server instructions: plain words, quoted phrases, tag:, date:, rating:, make:, type: …). Returns at most a fixed number of photos; photos_truncated means there are more: narrow the query.';

	/**
	 * @return array<string, StringType>
	 */
	public function schema(JsonSchema $schema): array
	{
		return [
			'term' => $schema->string()->required()->description('Search query, for example: tag:holiday date:>=2024-06-01 "lake como".'),
			'album_id' => $schema->string()->description('Only search inside this regular album and its sub-albums. Smart, tag and person albums are refused.'),
		];
	}

	protected function run(Request $request): Response|ResponseFactory
	{
		$values = $request->validate([
			'term' => ['required', 'string'],
			'album_id' => ['sometimes', 'string'],
		]);
		$input = [RequestAttribute::TERM_ATTRIBUTE => base64_encode($values['term'])];
		if (isset($values['album_id'])) {
			$input[RequestAttribute::ALBUM_ID_ATTRIBUTE] = $values['album_id'];
		}

		$search_request = RequestBridge::resolve(GetSearchV3Request::class, $input);
		// The v3 search drops a tag or person album as origin and searches
		// everywhere: refuse it rather than return photos from outside it.
		if ($search_request->album !== null && $search_request->origin() === null) {
			return Response::error('album_id must be a regular album: a tag or person album cannot scope a search.');
		}

		$controller = resolve(SearchListingController::class);
		$photos = $controller->photos($search_request);

		return Response::structured([
			'albums' => Present::albums($controller->albums($search_request), Auth::id()),
			'photos' => Present::photos($photos),
			'photos_truncated' => $photos->is_truncated,
		]);
	}
}
