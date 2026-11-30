<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\User;

use App\Enum\UserUploadTrustLevel;
use App\Exceptions\ConflictingPropertyException;
use App\Exceptions\InvalidPropertyException;
use App\Exceptions\ModelDBException;
use App\Models\User;
use App\Repositories\ConfigManager;
use Illuminate\Support\Facades\Hash;

class Save
{
	public function __construct(
		protected readonly ConfigManager $config_manager,
		protected readonly AssertIdentifierIsUnambiguous $assert_identifier_is_unambiguous,
	) {
	}

	/**
	 * @param User        $user
	 * @param string      $username
	 * @param string|null $password              see {@link HasPasswordTrait::password()} for the difference between the values `''` and `null`
	 * @param bool        $may_upload            implies $may_share and $may_edit (FR-118-22)
	 * @param bool        $may_edit_own_settings
	 *
	 * @return void
	 *
	 * @throws InvalidPropertyException
	 * @throws ModelDBException
	 */
	public function do(User $user,
		string $username,
		#[\SensitiveParameter] ?string $password,
		bool $may_upload,
		bool $may_edit_own_settings,
		bool $may_administrate = false,
		?int $quota_kb = null,
		?string $note = null,
		?UserUploadTrustLevel $upload_trust_level = null,
		?string $server_path = null,
		bool $may_share = false,
		bool $may_edit = false,
		bool $may_use_mcp = false,
	): void {
		if (User::query()
			->where('username', '=', $username)
			->where('id', '!=', $user->id)
			->count() !== 0
		) {
			throw new ConflictingPropertyException('Username already exists');
		}
		$this->assert_identifier_is_unambiguous->username($username, $user->id);

		if ($quota_kb === 0) {
			$default_bytes = $this->config_manager->getValueAsByteSize('default_user_quota');
			$quota_kb = $default_bytes === 0 ? null : max(1, intdiv($default_bytes, 1024));
		}

		$user->username = $username;
		$user->may_upload = $may_upload;
		// Upload implies share and edit (FR-118-22).
		$user->may_share = $may_share || $may_upload;
		$user->may_edit = $may_edit || $may_upload;
		$user->may_use_mcp = $may_use_mcp;
		$user->may_edit_own_settings = $may_edit_own_settings;
		$user->may_administrate = $may_administrate;
		$user->note = $note;
		$user->quota_kb = $quota_kb;
		if ($upload_trust_level !== null) {
			$user->upload_trust_level = $upload_trust_level;
		}
		$user->server_path = $server_path;
		if ($password !== null && $password !== '') {
			$user->password = Hash::make($password);
		}
		$user->save();
	}
}
