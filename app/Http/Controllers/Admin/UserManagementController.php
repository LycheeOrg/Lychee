<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Http\Controllers\Admin;

use App\Actions\Statistics\Spaces;
use App\Actions\User\Create;
use App\Actions\User\Save;
use App\DTO\UserSpaceUsage;
use App\Enum\CacheTag;
use App\Events\TaggedRouteCacheUpdated;
use App\Exceptions\UnauthorizedException;
use App\Http\Requests\UserManagement\AddUserRequest;
use App\Http\Requests\UserManagement\DeleteUserRequest;
use App\Http\Requests\UserManagement\ManagmentListUsersRequest;
use App\Http\Requests\UserManagement\SetUserSettingsRequest;
use App\Http\Resources\Models\UserManagementResource;
use App\Models\User;
use Illuminate\Routing\Controller;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;
use function Safe\parse_url;

/**
 * Controller responsible for user management.
 */
class UserManagementController extends Controller
{
	/**
	 * Get the list of users for management purposes.
	 *
	 * @return Collection<array-key, UserManagementResource>
	 */
	public function list(ManagmentListUsersRequest $request, Spaces $spaces): Collection
	{
		/** @var Collection<int,User> $users */
		$users = User::select(['id', 'username', 'may_administrate', 'may_upload', 'may_share', 'may_edit', 'may_use_mcp', 'may_edit_own_settings', 'quota_kb', 'description', 'note', 'upload_trust_level', 'server_path'])->orderBy('id', 'asc')->get();
		$spaces_per_user = $spaces->getFullSpacePerUser();
		$zipped = $users->zip($spaces_per_user);

		return $zipped->map(fn ($item) => new UserManagementResource($item[0], $item[1], $request->verify()->is_supporter()));
	}

	/**
	 * Save modification done to a user.
	 * Note that an admin can change the password of a user at will.
	 */
	public function save(SetUserSettingsRequest $request, Save $save): void
	{
		$save->do(
			user: $request->user2(),
			username: $request->username(),
			password: $request->password(),
			may_upload: $request->mayUpload(),
			may_edit_own_settings: $request->mayEditOwnSettings(),
			may_administrate: $request->mayAdministrate(),
			quota_kb: $request->quota_kb(),
			note: $request->note(),
			upload_trust_level: $request->uploadTrustLevel(),
			server_path: $request->serverPath(),
			may_share: $request->mayShare(),
			may_edit: $request->mayEdit(),
			may_use_mcp: $request->mayUseMcp(),
		);

		TaggedRouteCacheUpdated::dispatch(CacheTag::USERS);
	}

	/**
	 * Deletes a user.
	 *
	 * The albums and photos owned by the user are re-assigned to the
	 * admin user.
	 */
	public function delete(DeleteUserRequest $request): void
	{
		if ($request->user2()->id === Auth::id()) {
			throw new UnauthorizedException('You are not allowed to delete yourself');
		}
		$request->user2()->delete();

		TaggedRouteCacheUpdated::dispatch(CacheTag::USERS);
	}

	/**
	 * Create a new user.
	 */
	public function create(AddUserRequest $request, Create $create): UserManagementResource
	{
		$user = $create->do(
			username: $request->username(),
			password: $request->password(),
			may_upload: $request->mayUpload(),
			may_edit_own_settings: $request->mayEditOwnSettings(),
			may_administrate: $request->mayAdministrate(),
			quota_kb: $request->quota_kb(),
			note: $request->note(),
			upload_trust_level: $request->uploadTrustLevel(),
			server_path: $request->serverPath(),
			may_share: $request->mayShare(),
			may_edit: $request->mayEdit(),
			may_use_mcp: $request->mayUseMcp(),
		);

		TaggedRouteCacheUpdated::dispatch(CacheTag::USERS);

		return new UserManagementResource($user, new UserSpaceUsage(id: $user->id, username: $user->username, size: 0), $request->verify()->is_supporter());
	}

	/**
	 * Generate a temporary invitation link to the registration page.
	 *
	 * Maybe later expand on the functionalities of this endpoint to allow preselection of groups for example.
	 *
	 * @return array{invitation_link:string,valid_for:int}
	 */
	public function invitationLink(ManagmentListUsersRequest $request): array
	{
		// First we must sign the api link to allow the user to register via the API.
		$invitation_api_link = URL::temporarySignedRoute(
			'register-api', // This should match the route name for /register
			now()->addDays($request->configs()->getValueAsInt('user_invitation_ttl')),
		);
		Log::warning(
			'User Management: Generating invitation link for registration API',
			['invitation_api_link' => $invitation_api_link, 'valid_for_days' => $request->configs()->getValueAsInt('user_invitation_ttl')]
		);

		// Then we extract the query string from the API link and append it to the registration route.
		// This allows the registration page to set the signature and expiration for the api call later.
		$query = parse_url($invitation_api_link, PHP_URL_QUERY);
		$invitation_link = route('register') . ($query !== '' && is_string($query) ? ('?' . $query) : '');

		return ['invitation_link' => $invitation_link, 'valid_for' => $request->configs()->getValueAsInt('user_invitation_ttl')];
	}
}