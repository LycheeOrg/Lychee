<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Http\Controllers\Admin;

use App\Contracts\Models\AbstractAlbum;
use App\Http\Requests\Comment\ListCommentsRequest;
use App\Http\Resources\Comment\CommentModerationItemResource;
use App\Http\Resources\Comment\CommentModerationPageResource;
use App\Http\Resources\Comment\CommentResource;
use App\Models\Album;
use App\Models\AlbumComment;
use App\Models\User;
use App\Policies\AlbumPolicy;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

/**
 * Admin listing of album comments for the Moderation page (Feature 133,
 * FR-133-12). Pro: `support:pro` on the route.
 */
class CommentModerationController extends Controller
{
	/** Rows per page (FR-133-12). */
	public const PAGE_SIZE = 100;

	public function index(ListCommentsRequest $request): CommentModerationPageResource
	{
		$page = AlbumComment::query()
			->with(['user:id,username,display_name'])
			->when($request->album_id !== null, fn ($q) => $q->where('album_id', '=', $request->album_id))
			->orderByDesc('id')
			->paginate(self::PAGE_SIZE, ['*'], 'page', $request->page);

		/** @var AlbumComment[] $comments */
		$comments = $page->items();
		$album_ids = array_values(array_unique(array_map(fn (AlbumComment $c): string => $c->album_id, $comments)));
		// The album's defaults ($with) are dropped; its base record holds the title and the comment switch.
		// Every comment's album is a regular album (`album_comments.album_id` references `albums`, cascading).
		$base_class = ['base_class' => fn (BelongsTo $query) => $query->without(['owner', 'statistics'])];
		$albums = Album::query()->setEagerLoads($base_class)->findMany($album_ids)->mapWithKeys(fn (Album $album): array => [$album->id => $album])->all();
		// D23: an admin edits their own comment only where the album takes comments, as PATCH checks.
		$may_comment = array_map(fn (Album $album): bool => Gate::check(AlbumPolicy::CAN_COMMENT, [AbstractAlbum::class, $album]), $albums);

		/** @var User $admin */
		$admin = Auth::user();

		return new CommentModerationPageResource(
			items: array_map(fn (AlbumComment $c): CommentModerationItemResource => new CommentModerationItemResource(
				comment: CommentResource::fromModel($c, $admin, $may_comment[$c->album_id]),
				album_title: $albums[$c->album_id]->title,
			), $comments),
			current_page: $page->currentPage(),
			last_page: $page->lastPage(),
			total: $page->total(),
		);
	}
}
