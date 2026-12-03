<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Http\Resources\Models;

use App\DTO\UserSpaceUsage;
use App\Enum\UserUploadTrustLevel;
use App\Models\User;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript()]
class UserManagementResource extends Data
{
	public int $id;
	public string $username;
	public bool $may_administrate;
	public bool $may_upload;
	public bool $may_share;
	public bool $may_edit;
	public bool $may_use_mcp;
	public bool $may_edit_own_settings;
	public bool $is_owner;

	public UserUploadTrustLevel $upload_trust_level;
	public ?string $server_path;

	public ?int $quota_kb = null;
	public ?string $description = null;
	public ?string $note = null;
	public ?int $space = null;

	/**
	 * @param User           $user
	 * @param UserSpaceUsage $space_usage
	 * @param bool           $is_se
	 *
	 * @return void
	 */
	public function __construct(User $user, UserSpaceUsage $space_usage, bool $is_se)
	{
		$this->id = $user->id;
		$this->username = $user->username;
		$this->is_owner = $user->may_administrate && $user->id === request()->configs()->getValueAsInt('owner_id');
		$this->may_administrate = $user->may_administrate;
		$this->may_upload = $user->may_upload || $user->may_administrate;
		$this->may_share = $user->may_share || $user->may_administrate;
		$this->may_edit = $user->may_edit || $user->may_administrate;
		$this->may_use_mcp = $user->may_use_mcp || $user->may_administrate;
		$this->may_edit_own_settings = $user->may_edit_own_settings || $user->may_administrate;
		$this->upload_trust_level = $user->upload_trust_level;
		$this->server_path = $user->server_path;
		if ($is_se) {
			$this->quota_kb = $user->quota_kb;
			$this->description = $user->description;
			$this->note = $user->note;
			$this->space = $space_usage->size;
		}
		if ($user->id !== $space_usage->id) {
			throw new \RuntimeException('User and space id do not match');
		}
	}
}
