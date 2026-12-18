<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Http\Controllers\Gallery;

use App\Actions\Comment\CommentAuthorship;
use App\Constants\PhotoAlbum as PA;
use App\Contracts\Http\Requests\RequestAttribute;
use App\Contracts\Models\AbstractAlbum;
use App\Http\Requests\Comment\DeleteCommentsRequest;
use App\Http\Requests\Comment\GetAlbumCommentsRequest;
use App\Http\Requests\Comment\StoreCommentRequest;
use App\Http\Requests\Comment\UpdateCommentRequest;
use App\Http\Resources\Comment\CommentPageResource;
use App\Http\Resources\Comment\CommentResource;
use App\Models\AlbumComment;
use App\Models\User;
use App\Policies\AlbumPolicy;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Album comments (Feature 133). Pro: `support:pro` on the routes.
 */
class AlbumCommentController extends Controller
{
	/** Comments per page (D5). */
	public const PAGE_SIZE = 50;

	/**
	 * A page of the album's comments, or of one photo's, oldest first
	 * (FR-133-07): the newest page first, older ones through the cursor.
	 */
	public function index(GetAlbumCommentsRequest $request): CommentPageResource
	{
		$rows = AlbumComment::query()
			->with(['user:id,username,display_name'])
			->where('album_id', '=', $request->album?->id)
			->when($request->photo_id !== null, fn ($q) => $q->where('photo_id', '=', $request->photo_id))
			->when($request->photo_id === null && $request->without_photo, fn ($q) => $q->whereNull('photo_id'))
			->when($request->cursor !== null, fn ($q) => $q->where('id', '<', $request->cursor))
			->orderByDesc('id')
			->limit(self::PAGE_SIZE + 1)
			->get();

		$has_older = $rows->count() > self::PAGE_SIZE;
		$page = $rows->take(self::PAGE_SIZE)->reverse()->values();

		/** @var User|null $reader */
		$reader = Auth::user();
		$may_comment = Gate::check(AlbumPolicy::CAN_COMMENT, [AbstractAlbum::class, $request->album]);

		return new CommentPageResource(
			comments: $page->map(fn (AlbumComment $c): CommentResource => CommentResource::fromModel($c, $reader, $may_comment))->all(),
			next_cursor: $has_older ? $page->first()?->id : null,
		);
	}

	/**
	 * Write a comment (FR-133-05): about a photo when one is given
	 * (FR-133-06, FR-133-14), under the guest's name for a guest.
	 */
	public function store(StoreCommentRequest $request): CommentResource
	{
		/** @var User|null $writer */
		$writer = Auth::user();

		$comment = DB::transaction(function () use ($request, $writer): AlbumComment {
			$this->holdPhotoInAlbum($request->album?->id, $request->photo_id);

			return AlbumComment::query()->create([
				'album_id' => $request->album?->id,
				'photo_id' => $request->photo_id,
				'user_id' => $writer?->id,
				'guest_name' => $writer === null ? $request->guest_name : null,
				'content' => $request->comment_content,
			]);
		});
		$comment->load(['user:id,username,display_name']);

		// The request checked `CAN_COMMENT`.
		return CommentResource::fromModel($comment, $writer, may_comment: true);
	}

	/**
	 * The author changes the content (FR-133-13, D14).
	 */
	public function update(UpdateCommentRequest $request): CommentResource
	{
		$comment = $request->comment;
		$comment->content = $request->comment_content;
		$comment->edited_at = Carbon::now();
		$comment->save();
		$comment->load(['user:id,username,display_name']);

		/** @var User $author */
		$author = Auth::user();

		// The request checked `CAN_COMMENT`.
		return CommentResource::fromModel($comment, $author, may_comment: true);
	}

	/**
	 * Delete 1 … 500 comments in one transaction (FR-133-10, NFR-133-03).
	 */
	public function destroy(DeleteCommentsRequest $request): Response
	{
		$ids = $request->comments->pluck('id')->all();
		DB::transaction(fn () => AlbumComment::query()->whereIn('id', $ids)->delete());

		/** @var User $user */
		$user = Auth::user();
		$others = $request->comments->reject(fn (AlbumComment $c): bool => CommentAuthorship::isAuthor($user, $c));
		if ($others->isNotEmpty()) {
			// TE-133-01: who, how many, where; never the content or guest names.
			Log::info('Album comments deleted by an admin', [
				'user_id' => $user->id,
				'count' => $others->count(),
				'album_ids' => $others->pluck('album_id')->unique()->sort()->values()->all(),
			]);
		}

		return response()->noContent();
	}

	/**
	 * FR-133-06: the photo is still in the album as the comment goes in. Its
	 * link stays locked until the comment is stored, so a photo that leaves
	 * the album meanwhile either refuses the comment or clears it on leaving.
	 *
	 * @throws ValidationException
	 */
	private function holdPhotoInAlbum(?string $album_id, ?string $photo_id): void
	{
		if ($photo_id === null) {
			return;
		}

		$link = DB::table(PA::PHOTO_ALBUM)
			->where(PA::ALBUM_ID, '=', $album_id)
			->where(PA::PHOTO_ID, '=', $photo_id)
			->sharedLock()
			->first([PA::PHOTO_ID]);
		if ($link === null) {
			throw ValidationException::withMessages([RequestAttribute::PHOTO_ID_ATTRIBUTE => 'The photo is no longer in the album.']);
		}
	}
}
