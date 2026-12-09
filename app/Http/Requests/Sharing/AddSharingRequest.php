<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Http\Requests\Sharing;

use App\Contracts\Http\Requests\HasAccessPermissionResource;
use App\Contracts\Http\Requests\HasAlbumIds;
use App\Contracts\Http\Requests\HasUserGroupIds;
use App\Contracts\Http\Requests\HasUserIds;
use App\Contracts\Http\Requests\RequestAttribute;
use App\Contracts\Models\AbstractAlbum;
use App\Http\Requests\BaseApiRequest;
use App\Http\Requests\Traits\HasHeldGrantsTrait;
use App\Http\Resources\Models\AccessPermissionResource;
use App\Policies\AlbumPolicy;
use App\Rules\BooleanRequireConfigRule;
use App\Rules\BooleanRequireSupportRule;
use App\Rules\HeldGrantRule;
use App\Rules\IntegerIDRule;
use App\Rules\RandomIDRule;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use LycheeVerify\Contract\Status;

/**
 * Represents a request for setting the shares of specific albums.
 *
 * Only the owner of the album (or the admin) can set the shares.
 */
class AddSharingRequest extends BaseApiRequest implements HasAlbumIds, HasUserIds, HasAccessPermissionResource, HasUserGroupIds
{
	use HasHeldGrantsTrait;

	/**
	 * @var array<int>
	 */
	public protected(set) array $user_ids = [];

	/**
	 * @var array<int,int>
	 */
	public protected(set) array $user_group_ids = [];
	public protected(set) AccessPermissionResource $perm_resource;

	/**
	 * @var string[]
	 */
	public protected(set) array $album_ids = [];

	/**
	 * {@inheritDoc}
	 */
	public function authorize(): bool
	{
		return Gate::check(AlbumPolicy::CAN_SHARE_ID, [AbstractAlbum::class, $this->album_ids]);
	}

	/**
	 * {@inheritDoc}
	 */
	public function rules(): array
	{
		return [
			RequestAttribute::ALBUM_IDS_ATTRIBUTE => 'required|array|min:1',
			RequestAttribute::ALBUM_IDS_ATTRIBUTE . '.*' => ['required', new RandomIDRule(false)],
			RequestAttribute::USER_IDS_ATTRIBUTE => 'present|array',
			RequestAttribute::USER_IDS_ATTRIBUTE . '.*' => ['required', new IntegerIDRule(false)],
			RequestAttribute::USER_GROUP_IDS_ATTRIBUTE => 'present|array',
			RequestAttribute::USER_GROUP_IDS_ATTRIBUTE . '.*' => ['required', new IntegerIDRule(false)],
			RequestAttribute::GRANTS_DOWNLOAD_ATTRIBUTE => ['required', 'boolean'],
			RequestAttribute::GRANTS_FULL_PHOTO_ACCESS_ATTRIBUTE => ['required', 'boolean'],
			RequestAttribute::GRANTS_UPLOAD_ATTRIBUTE => ['required', 'boolean', new HeldGrantRule($this->holdsUploadGrant())],
			RequestAttribute::GRANTS_EDIT_ATTRIBUTE => ['required', 'boolean', new HeldGrantRule($this->holdsEditGrants())],
			RequestAttribute::GRANTS_DELETE_ATTRIBUTE => ['required', 'boolean', new HeldGrantRule($this->holdsEditGrants())],
			RequestAttribute::GRANTS_MOVE_ATTRIBUTE => ['required', 'boolean', new HeldGrantRule($this->holdsEditGrants())],
			RequestAttribute::GRANTS_HIGHLIGHT_ATTRIBUTE => ['required', 'boolean', new HeldGrantRule($this->holdsEditGrants())],
			RequestAttribute::GRANTS_CULL_ATTRIBUTE => ['required', 'boolean', new HeldGrantRule($this->holdsEditGrants()), new BooleanRequireSupportRule(false, $this->verify(), Status::PRO_EDITION), new BooleanRequireConfigRule('culling_enabled', $this->configs())],
		];
	}

	/**
	 * {@inheritDoc}
	 *
	 * @throws ValidationException if no users or groups are specified
	 */
	protected function processValidatedValues(array $values, array $files): void
	{
		$this->album_ids = $values[RequestAttribute::ALBUM_IDS_ATTRIBUTE];
		$this->user_ids = $values[RequestAttribute::USER_IDS_ATTRIBUTE];
		$this->user_group_ids = $values[RequestAttribute::USER_GROUP_IDS_ATTRIBUTE];

		if ($this->user_ids === [] && $this->user_group_ids === []) {
			// If no users or groups are specified, we do not create a permission.
			throw ValidationException::withMessages([RequestAttribute::USER_IDS_ATTRIBUTE => 'You must specify at least one user or group to share with.']);
		}

		$this->perm_resource = new AccessPermissionResource(
			grants_edit: static::toBoolean($values[RequestAttribute::GRANTS_EDIT_ATTRIBUTE]),
			grants_delete: static::toBoolean($values[RequestAttribute::GRANTS_DELETE_ATTRIBUTE]),
			grants_move: static::toBoolean($values[RequestAttribute::GRANTS_MOVE_ATTRIBUTE]),
			grants_download: static::toBoolean($values[RequestAttribute::GRANTS_DOWNLOAD_ATTRIBUTE]),
			grants_full_photo_access: static::toBoolean($values[RequestAttribute::GRANTS_FULL_PHOTO_ACCESS_ATTRIBUTE]),
			grants_upload: static::toBoolean($values[RequestAttribute::GRANTS_UPLOAD_ATTRIBUTE]),
			grants_highlight: static::toBoolean($values[RequestAttribute::GRANTS_HIGHLIGHT_ATTRIBUTE]),
			grants_cull: static::toBoolean($values[RequestAttribute::GRANTS_CULL_ATTRIBUTE]),
		);
	}
}