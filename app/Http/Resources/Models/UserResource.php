<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Http\Resources\Models;

use App\Enum\UserSharedAlbumsVisibility;
use App\Models\User;
use App\Policies\UserPolicy;
use Illuminate\Support\Facades\Gate;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript()]
class UserResource extends Data
{
	public ?int $id;
	public ?bool $has_token;
	public ?string $username;
	public ?string $email;
	public ?string $display_name;
	public bool $is_ldap;
	public bool $may_administrate;
	public UserSharedAlbumsVisibility $shared_albums_visibility;
	/** URL of the MCP server when this user may use it, else null (Feature 125, FR-125-13). */
	public ?string $mcp_url;

	public function __construct(?User $user)
	{
		$this->id = $user?->id;
		$this->has_token = $user?->token !== null;
		$this->username = $user?->username;
		$this->email = $user?->email;
		$this->display_name = $user?->display_name;
		$this->is_ldap = $user->is_ldap ?? false;
		$this->may_administrate = $user->may_administrate ?? false;
		$this->shared_albums_visibility = $user->shared_albums_visibility ?? UserSharedAlbumsVisibility::DEFAULT;
		$this->mcp_url = self::mcpUrl($user);
	}

	private static function mcpUrl(?User $user): ?string
	{
		if ($user === null || config('features.mcp') !== true || config('features.v8') !== true) {
			return null;
		}

		return Gate::forUser($user)->check(UserPolicy::CAN_USE_MCP, [User::class]) ? url('/mcp') : null;
	}
}
