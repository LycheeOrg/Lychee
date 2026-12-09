<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Http\Controllers\Gallery;

use App\Actions\Album\ListAlbums;
use App\Actions\Sharing\Propagate;
use App\Actions\Sharing\PurgeAlbumUserThumbs;
use App\Actions\Sharing\Share;
use App\Constants\AccessPermissionConstants as APC;
use App\Events\AccessPermissionChanged;
use App\Events\AlbumListingCacheFlushRequested;
use App\Exceptions\Internal\LycheeLogicException;
use App\Http\Requests\Sharing\AddSharingRequest;
use App\Http\Requests\Sharing\DeleteSharingRequest;
use App\Http\Requests\Sharing\EditSharingRequest;
use App\Http\Requests\Sharing\ListAllSharingRequest;
use App\Http\Requests\Sharing\ListSharingRequest;
use App\Http\Requests\Sharing\PropagateSharingRequest;
use App\Http\Resources\Models\AccessPermissionResource;
use App\Http\Resources\Models\TargetAlbumResource;
use App\Models\AccessPermission;
use App\Models\Album;
use App\Models\BaseAlbumImpl;
use App\Models\User;
use Illuminate\Routing\Controller;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

/**
 * Controller responsible for the config.
 */
class SharingController extends Controller
{
	/**
	 * Create a new Sharing link between a user and an album.
	 *
	 * @param AddSharingRequest $request
	 * @param Share             $share
	 *
	 * @return array<string|int,AccessPermissionResource>
	 */
	public function create(AddSharingRequest $request, Share $share): array
	{
		// delete any already created.
		AccessPermission::whereIn(APC::BASE_ALBUM_ID, $request->album_ids)
			->where(fn ($q) => $q->whereIn(APC::USER_ID, $request->user_ids)
				->orWhereIn(APC::USER_GROUP_ID, $request->user_group_ids))
			->delete();

		$access_permissions = [];

		// Not optimal, but this is barely used, so who cares.
		// A better approach would be to do a massive insert in a single SQL query from the cross product.
		foreach ($request->album_ids as $album_id) {
			foreach ($request->user_ids as $user_id) {
				// Create a new sharing permission for each user and album combination.
				// This is not optimal, but it is simple and works.
				// A better approach would be to do a massive insert in a single SQL query from the cross product.
				$access_permissions[] = $share->do(
					access_permission_resource: $request->perm_resource,
					user_id: $user_id,
					base_album_id: $album_id
				);
			}
			foreach ($request->user_group_ids as $user_group_id) {
				// Create a new sharing permission for each user group and album combination.
				// This is not optimal, but it is simple and works.
				// A better approach would be to do a massive insert in a single SQL query from the cross product.
				$access_permissions[] = $share->do(
					access_permission_resource: $request->perm_resource,
					user_group_id: $user_group_id,
					base_album_id: $album_id
				);
			}
		}

		foreach ($request->album_ids as $album_id) {
			AccessPermissionChanged::dispatch($album_id);
		}

		return AccessPermissionResource::collect($access_permissions);
	}

	/**
	 * Edit sharing permissions.
	 *
	 * @param EditSharingRequest $request
	 *
	 * @return AccessPermissionResource
	 */
	public function edit(EditSharingRequest $request): AccessPermissionResource
	{
		$perm = $request->perm;
		$perm->update([
			'grants_full_photo_access' => $request->perm_resource->grants_full_photo_access,
			'grants_download' => $request->perm_resource->grants_download,
			'grants_upload' => $request->perm_resource->grants_upload,
			'grants_edit' => $request->perm_resource->grants_edit,
			'grants_delete' => $request->perm_resource->grants_delete,
			'grants_move' => $request->perm_resource->grants_move,
			'grants_highlight' => $request->perm_resource->grants_highlight,
			'grants_cull' => $request->perm_resource->grants_cull,
		]);

		AccessPermissionChanged::dispatch($perm->base_album_id);

		return AccessPermissionResource::fromModel($perm);
	}

	/**
	 * List sharing permissions.
	 *
	 * @param ListSharingRequest $request
	 *
	 * @return Collection<string|int, \App\Http\Resources\Models\AccessPermissionResource>
	 */
	public function list(ListSharingRequest $request): Collection
	{
		$query = AccessPermission::with(['album', 'user', 'user_group']);
		$query = $query->where(APC::BASE_ALBUM_ID, '=', $request->album->id);
		$query = $query->where(fn ($q) => $q->whereNotNull(APC::USER_ID)
			->orWhereNotNull(APC::USER_GROUP_ID));

		return AccessPermissionResource::collect($query->get());
	}

	/**
	 * List all sharing permissions.
	 *
	 * @param ListAllSharingRequest $request
	 *
	 * @return Collection<string|int, \App\Http\Resources\Models\AccessPermissionResource>
	 */
	public function listAll(ListAllSharingRequest $request): Collection
	{
		$query = AccessPermission::with(['album', 'user', 'user_group']);
		$query = $query->when(
			!Auth::user()->may_administrate,
			fn ($q) => $q->whereIn('base_album_id', BaseAlbumImpl::select('id')
				->where('owner_id', '=', Auth::id()))
		);
		$query = $query->where(fn ($q) => $q->whereNotNull(APC::USER_ID)
			->orWhereNotNull(APC::USER_GROUP_ID));
		$query = $query->orderBy('base_album_id', 'asc');

		return AccessPermissionResource::collect($query->get());
	}

	/**
	 * Get the list of albums.
	 *
	 * @return array<string|int,TargetAlbumResource>
	 */
	public function listAlbums(ListAllSharingRequest $request, ListAlbums $list_albums): array
	{
		/** @var User $user */
		$user = Auth::user();
		if ($user->may_administrate) {
			$owner_id = null;
		} else {
			$owner_id = $user->id;
		}

		return TargetAlbumResource::collect(
			$list_albums->do(
				albums_filtering: resolve(Collection::class),
				parent_id: null,
				owner_id: $owner_id
			)
		);
	}

	/**
	 * Delete sharing permissions.
	 *
	 * @param DeleteSharingRequest $request
	 *
	 * @return void
	 */
	public function delete(DeleteSharingRequest $request, PurgeAlbumUserThumbs $purge_thumbs): void
	{
		$perm = $request->perm;
		$base_album_id = $perm->base_album_id;
		AccessPermission::query()->where('id', '=', $perm->id)->delete();

		$purge_thumbs->forBaseAlbums([$base_album_id]);

		AccessPermissionChanged::dispatch($base_album_id);
	}

	/**
	 * Propagate sharing permissions.
	 *
	 * @param PropagateSharingRequest $request
	 *
	 * @return void
	 */
	public function propagate(PropagateSharingRequest $request, Propagate $propagate): void
	{
		$album = $request->album;
		if (!$album instanceof Album) {
			throw new LycheeLogicException('Only albums can have any descandants.');
		}

		if ($request->shall_override) {
			$propagate->overwrite($album);
		} else {
			$propagate->update($album);
		}

		AlbumListingCacheFlushRequested::dispatch();
	}
}
