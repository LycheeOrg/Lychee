<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Http\Requests\UserManagement;

use App\Contracts\Http\Requests\HasNote;
use App\Contracts\Http\Requests\HasPassword;
use App\Contracts\Http\Requests\HasQuotaKB;
use App\Contracts\Http\Requests\HasUser;
use App\Contracts\Http\Requests\HasUsername;
use App\Contracts\Http\Requests\RequestAttribute;
use App\Enum\UserUploadTrustLevel;
use App\Http\Requests\BaseApiRequest;
use App\Http\Requests\Traits\HasNoteTrait;
use App\Http\Requests\Traits\HasPasswordTrait;
use App\Http\Requests\Traits\HasQuotaKBTrait;
use App\Http\Requests\Traits\HasUsernameTrait;
use App\Http\Requests\Traits\HasUserTrait;
use App\Models\User;
use App\Policies\UserPolicy;
use App\Rules\BooleanRequireSupportRule;
use App\Rules\IntegerIDRule;
use App\Rules\IntegerRequireSupportRule;
use App\Rules\OwnerIdRule;
use App\Rules\PasswordRule;
use App\Rules\ServerPathRule;
use App\Rules\StringRequireSupportRule;
use App\Rules\UsernameRule;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rules\Enum;

class SetUserSettingsRequest extends BaseApiRequest implements HasUsername, HasPassword, HasUser, HasQuotaKB, HasNote
{
	use HasUsernameTrait;
	use HasPasswordTrait;
	use HasUserTrait;
	use HasQuotaKBTrait;
	use HasNoteTrait;

	protected bool $may_upload = false;
	protected bool $may_share = false;
	protected bool $may_edit = false;
	protected bool $may_use_mcp = false;
	protected bool $may_edit_own_settings = false;
	protected bool $may_administrate = false;
	protected ?UserUploadTrustLevel $upload_trust_level = null;
	protected ?string $server_path = null;

	/**
	 * {@inheritDoc}
	 */
	public function authorize(): bool
	{
		return Gate::check(UserPolicy::CAN_CREATE_OR_EDIT_OR_DELETE, [User::class]);
	}

	/**
	 * {@inheritDoc}
	 */
	public function rules(): array
	{
		return [
			RequestAttribute::ID_ATTRIBUTE => ['required', new IntegerIDRule(false), new OwnerIdRule($this->configs())],
			RequestAttribute::USERNAME_ATTRIBUTE => ['required', new UsernameRule(), 'min:1'],
			RequestAttribute::PASSWORD_ATTRIBUTE => ['sometimes', new PasswordRule(false)],
			RequestAttribute::MAY_UPLOAD_ATTRIBUTE => 'present|boolean',
			RequestAttribute::MAY_SHARE_ATTRIBUTE => 'present|boolean',
			RequestAttribute::MAY_EDIT_ATTRIBUTE => 'present|boolean',
			RequestAttribute::MAY_USE_MCP_ATTRIBUTE => 'present|boolean',
			RequestAttribute::MAY_EDIT_OWN_SETTINGS_ATTRIBUTE => 'present|boolean',
			RequestAttribute::MAY_ADMINISTRATE => ['sometimes', 'boolean', new BooleanRequireSupportRule(false, $this->verify())],
			RequestAttribute::UPLOAD_TRUST_LEVEL_ATTRIBUTE => ['sometimes', new Enum(UserUploadTrustLevel::class)],
			RequestAttribute::HAS_QUOTA_ATTRIBUTE => ['sometimes', 'boolean', new BooleanRequireSupportRule(false, $this->verify())],
			RequestAttribute::QUOTA_ATTRIBUTE => ['sometimes', 'int', new IntegerRequireSupportRule(0, $this->verify())],
			RequestAttribute::NOTE_ATTRIBUTE => ['sometimes', 'nullable', 'string', new StringRequireSupportRule('', $this->verify())],
			RequestAttribute::SERVER_PATH_ATTRIBUTE => ['sometimes', 'nullable', 'string', new ServerPathRule()],
		];
	}

	/**
	 * {@inheritDoc}
	 */
	protected function processValidatedValues(array $values, array $files): void
	{
		$this->username = $values[RequestAttribute::USERNAME_ATTRIBUTE];
		if (array_key_exists(RequestAttribute::PASSWORD_ATTRIBUTE, $values)) {
			// See {@link HasPasswordTrait::password()} for an explanation
			// of the semantic difference between `null` and `''`.
			$this->password = $values[RequestAttribute::PASSWORD_ATTRIBUTE] ?? '';
		} else {
			$this->password = null;
		}
		$this->may_upload = static::toBoolean($values[RequestAttribute::MAY_UPLOAD_ATTRIBUTE]);
		$this->may_share = static::toBoolean($values[RequestAttribute::MAY_SHARE_ATTRIBUTE]);
		$this->may_edit = static::toBoolean($values[RequestAttribute::MAY_EDIT_ATTRIBUTE]);
		$this->may_use_mcp = static::toBoolean($values[RequestAttribute::MAY_USE_MCP_ATTRIBUTE]);
		$this->may_edit_own_settings = static::toBoolean($values[RequestAttribute::MAY_EDIT_OWN_SETTINGS_ATTRIBUTE]);
		$this->may_administrate = static::toBoolean($values[RequestAttribute::MAY_ADMINISTRATE] ?? false);
		$this->upload_trust_level = isset($values[RequestAttribute::UPLOAD_TRUST_LEVEL_ATTRIBUTE])
			? UserUploadTrustLevel::from($values[RequestAttribute::UPLOAD_TRUST_LEVEL_ATTRIBUTE])
			: null;
		/** @var int $user_id */
		$user_id = $values[RequestAttribute::ID_ATTRIBUTE];
		$this->user2 = User::query()->findOrFail($user_id);
		$has_quota = static::toBoolean($values[RequestAttribute::HAS_QUOTA_ATTRIBUTE] ?? false);
		$this->quota_kb = $has_quota ? intval($values[RequestAttribute::QUOTA_ATTRIBUTE]) : null;
		$this->note = $values[RequestAttribute::NOTE_ATTRIBUTE] ?? '';
		// `server_path` is always considered sent (absent = `null`), but only the server owner
		// sets it (Feature 115, FR-115-19): anyone else keeps the stored value.
		$this->server_path = Gate::check(UserPolicy::CAN_EDIT_SERVER_PATH, [User::class])
			? ServerPathRule::normalise($values[RequestAttribute::SERVER_PATH_ATTRIBUTE] ?? null)
			: $this->user2->server_path;
	}

	public function mayUpload(): bool
	{
		return $this->may_upload;
	}

	public function mayShare(): bool
	{
		return $this->may_share;
	}

	public function mayEdit(): bool
	{
		return $this->may_edit;
	}

	public function mayUseMcp(): bool
	{
		return $this->may_use_mcp;
	}

	public function mayEditOwnSettings(): bool
	{
		return $this->may_edit_own_settings;
	}

	public function mayAdministrate(): bool
	{
		return $this->may_administrate;
	}

	public function uploadTrustLevel(): ?UserUploadTrustLevel
	{
		return $this->upload_trust_level;
	}

	public function serverPath(): ?string
	{
		return $this->server_path;
	}
}
