<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Mcp\Tools;

use App\Actions\Photo\Rating;
use App\Http\Requests\Photo\SetPhotoRatingRequest;
use App\Mcp\Support\RequestBridge;
use App\Models\User;
use App\Repositories\ConfigManager;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Support\Facades\Auth;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

/**
 * `set_photo_rating`, as `POST /api/v2/Photo::setRating`. Listed only
 * when ratings are enabled (FR-125-09).
 */
#[IsDestructive]
#[IsIdempotent]
class SetPhotoRatingTool extends BaseTool
{
	protected string $name = 'set_photo_rating';

	protected string $description = 'Set your own rating (1 to 5 stars) of a photo you can see, or remove it with 0.';

	public function shouldRegister(ConfigManager $configs): bool
	{
		return $configs->getValueAsBool('rating_enabled');
	}

	/**
	 * @return array<string, Type>
	 */
	public function schema(JsonSchema $schema): array
	{
		return [
			'photo_id' => $schema->string()->required()->description('Photo id.'),
			'rating' => $schema->integer()->min(0)->max(5)->required()->description('0 removes your rating, 1 to 5 sets it.'),
		];
	}

	protected function run(Request $request): ResponseFactory
	{
		$rating_request = RequestBridge::resolve(SetPhotoRatingRequest::class, $request->all());
		/** @var User $user */
		$user = Auth::user();
		resolve(Rating::class)->do($rating_request->photo, $user, $rating_request->rating);

		return Response::structured(['photo_id' => $rating_request->photo->id, 'rating' => $rating_request->rating]);
	}
}
