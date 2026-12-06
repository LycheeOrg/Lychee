<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Http\Requests\Album;

use App\Constants\AccessPermissionConstants as APC;
use App\Contracts\Http\Requests\HasAbstractAlbum;
use App\Contracts\Http\Requests\HasPassword;
use App\Contracts\Http\Requests\RequestAttribute;
use App\Contracts\Models\AbstractAlbum;
use App\Http\Requests\BaseApiRequest;
use App\Http\Requests\Traits\HasHeldGrantsTrait;
use App\Http\Resources\Models\Utils\AlbumProtectionPolicy;
use App\Models\AccessPermission;
use App\Models\User;
use App\Policies\AlbumPolicy;
use App\Rules\AlbumIDRule;
use App\Rules\BooleanRequireSupportRule;
use App\Rules\HeldGrantRule;
use App\Rules\PasswordRule;
use App\SmartAlbums\BaseSmartAlbum;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use LycheeVerify\Contract\Status;

class SetAlbumProtectionPolicyRequest extends BaseApiRequest implements HasAbstractAlbum, HasPassword
{
	use HasHeldGrantsTrait;

	public protected(set) ?string $password = null;

	public protected(set) ?AbstractAlbum $album = null;

	public protected(set) bool $is_password_provided;
	public protected(set) AlbumProtectionPolicy $album_protection_policy;

	/**
	 * {@inheritDoc}
	 */
	public function authorize(): bool
	{
		if ($this->album instanceof BaseSmartAlbum) {
			return Auth::user()?->may_administrate === true;
		}

		// A sharing decision, reserved to the owner (admins for smart albums).
		return Gate::check(AlbumPolicy::CAN_CHANGE_PROTECTION_POLICY, [AbstractAlbum::class, $this->album]);
	}

	/**
	 * {@inheritDoc}
	 */
	public function rules(): array
	{
		return [
			RequestAttribute::ALBUM_ID_ATTRIBUTE => ['required', new AlbumIDRule(false)],
			RequestAttribute::PASSWORD_ATTRIBUTE => ['sometimes', new PasswordRule(true)],
			RequestAttribute::IS_PUBLIC_ATTRIBUTE => 'required|boolean',
			RequestAttribute::IS_LINK_REQUIRED_ATTRIBUTE => 'required|boolean',
			RequestAttribute::IS_NSFW_ATTRIBUTE => 'required|boolean',
			RequestAttribute::GRANTS_DOWNLOAD_ATTRIBUTE => 'required|boolean',
			RequestAttribute::GRANTS_FULL_PHOTO_ACCESS_ATTRIBUTE => 'required|boolean',
			RequestAttribute::GRANTS_UPLOAD_ATTRIBUTE => ['required', 'boolean', new BooleanRequireSupportRule(false, $this->verify()), new HeldGrantRule($this->holdsUploadGrant(), $this->publicUploadAlreadyGranted())],
			// Feature 129, FR-129-07: guest grants, optional, absent keeps the stored value.
			RequestAttribute::GRANTS_HIGHLIGHT_ATTRIBUTE => ['sometimes', 'boolean', new HeldGrantRule($this->holdsEditGrants(), !$this->holdsEditGrants() && $this->publicGrantStored(APC::GRANTS_HIGHLIGHT))],
			RequestAttribute::GRANTS_CULL_ATTRIBUTE => ['sometimes', 'boolean', new HeldGrantRule($this->holdsEditGrants(), !$this->holdsEditGrants() && $this->publicGrantStored(APC::GRANTS_CULL)), ...($this->publicGrantStored(APC::GRANTS_CULL) ? [] : [new BooleanRequireSupportRule(false, $this->verify(), Status::PRO_EDITION)])],
		];
	}

	/**
	 * Whether the album's public permission already grants upload, so that
	 * resending it is keeping it, not handing it out (Q-118-09).
	 * It counts only for the album's owner: anyone else gets the same answer
	 * whatever the stored grant. No query when the held right decides.
	 */
	private function publicUploadAlreadyGranted(): bool
	{
		/** @var User|null $user */
		$user = Auth::user();
		$album_id = $this->input(RequestAttribute::ALBUM_ID_ATTRIBUTE);
		if ($user === null || $this->holdsUploadGrant() || !is_string($album_id)) {
			return false;
		}

		return AccessPermission::query()
			->join('base_albums', 'base_albums.id', '=', APC::ACCESS_PERMISSIONS . '.' . APC::BASE_ALBUM_ID)
			->where(APC::ACCESS_PERMISSIONS . '.' . APC::BASE_ALBUM_ID, '=', $album_id)
			->where('base_albums.owner_id', '=', $user->id)
			->whereNull(APC::ACCESS_PERMISSIONS . '.' . APC::USER_ID)
			->whereNull(APC::ACCESS_PERMISSIONS . '.' . APC::USER_GROUP_ID)
			->where(APC::ACCESS_PERMISSIONS . '.' . APC::GRANTS_UPLOAD, '=', true)
			->exists();
	}

	/**
	 * Whether the album's public permission already carries this grant, for
	 * the album's owner only, like {@see self::publicUploadAlreadyGranted()}.
	 */
	private function publicGrantStored(string $grant): bool
	{
		/** @var User|null $user */
		$user = Auth::user();
		$album_id = $this->input(RequestAttribute::ALBUM_ID_ATTRIBUTE);
		if ($user === null || !is_string($album_id)) {
			return false;
		}

		return AccessPermission::query()
			->join('base_albums', 'base_albums.id', '=', APC::ACCESS_PERMISSIONS . '.' . APC::BASE_ALBUM_ID)
			->where(APC::ACCESS_PERMISSIONS . '.' . APC::BASE_ALBUM_ID, '=', $album_id)
			->where('base_albums.owner_id', '=', $user->id)
			->whereNull(APC::ACCESS_PERMISSIONS . '.' . APC::USER_ID)
			->whereNull(APC::ACCESS_PERMISSIONS . '.' . APC::USER_GROUP_ID)
			->where(APC::ACCESS_PERMISSIONS . '.' . $grant, '=', true)
			->exists();
	}

	/**
	 * {@inheritDoc}
	 */
	protected function processValidatedValues(array $values, array $files): void
	{
		$this->album = $this->album_factory->findAbstractAlbumOrFail(
			$values[RequestAttribute::ALBUM_ID_ATTRIBUTE]
		);
		$this->album_protection_policy = new AlbumProtectionPolicy(
			is_public: static::toBoolean($values[RequestAttribute::IS_PUBLIC_ATTRIBUTE]),
			is_link_required: static::toBoolean($values[RequestAttribute::IS_LINK_REQUIRED_ATTRIBUTE]),
			is_nsfw: static::toBoolean($values[RequestAttribute::IS_NSFW_ATTRIBUTE]),
			grants_full_photo_access: static::toBoolean($values[RequestAttribute::GRANTS_FULL_PHOTO_ACCESS_ATTRIBUTE]),
			grants_download: static::toBoolean($values[RequestAttribute::GRANTS_DOWNLOAD_ATTRIBUTE]),
			grants_upload: static::toBoolean($values[RequestAttribute::GRANTS_UPLOAD_ATTRIBUTE]),
			grants_highlight: array_key_exists(RequestAttribute::GRANTS_HIGHLIGHT_ATTRIBUTE, $values) ? static::toBoolean($values[RequestAttribute::GRANTS_HIGHLIGHT_ATTRIBUTE]) : null,
			grants_cull: array_key_exists(RequestAttribute::GRANTS_CULL_ATTRIBUTE, $values) ? static::toBoolean($values[RequestAttribute::GRANTS_CULL_ATTRIBUTE]) : null,
		);
		$this->is_password_provided = array_key_exists(RequestAttribute::PASSWORD_ATTRIBUTE, $values);
		$this->password = $this->is_password_provided ? $values[RequestAttribute::PASSWORD_ATTRIBUTE] : null;
	}
}
