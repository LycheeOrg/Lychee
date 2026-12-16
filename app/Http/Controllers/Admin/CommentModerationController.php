<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Http\Controllers\Admin;

use App\Http\Requests\Comment\ListCommentsRequest;
use App\Http\Resources\Comment\CommentModerationItemResource;
use App\Http\Resources\Comment\CommentModerationPageResource;
use App\Http\Resources\Comment\CommentResource;
use App\Models\AlbumComment;
use App\Models\User;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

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
		/** @var array<string,string> $titles */
		$titles = DB::table('base_albums')->whereIn('id', $album_ids)->pluck('title', 'id')->all();

		/** @var User $admin */
		$admin = Auth::user();

		return new CommentModerationPageResource(
			items: array_map(fn (AlbumComment $c): CommentModerationItemResource => new CommentModerationItemResource(
				comment: CommentResource::fromModel($c, $admin),
				album_title: $titles[$c->album_id] ?? '',
			), $comments),
			current_page: $page->currentPage(),
			last_page: $page->lastPage(),
			total: $page->total(),
		);
	}
}
