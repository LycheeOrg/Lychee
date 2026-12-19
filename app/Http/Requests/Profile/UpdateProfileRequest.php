<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Http\Requests\Profile;

use App\Contracts\Http\Requests\HasPassword;
use App\Contracts\Http\Requests\RequestAttribute;
use App\Http\Requests\BaseApiRequest;
use App\Models\User;
use App\Policies\UserPolicy;
use App\Providers\AuthServiceProvider;
use App\Rules\CurrentPasswordRule;
use App\Rules\PasswordRule;
use App\Rules\UsernameRule;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

class UpdateProfileRequest extends BaseApiRequest implements HasPassword
{
	public protected(set) ?string $password = null;

	/**
	 * The new username chosen.
	 * If null, the user does not want to update it.
	 */
	public protected(set) ?string $username = null;
	public protected(set) ?string $email = null;

	/**
	 * The name shown to others, for example as the author of comments.
	 * Only applied when {@link UpdateProfileRequest::$has_display_name}: an omitted field leaves it unchanged.
	 */
	public protected(set) ?string $display_name = null;
	public protected(set) bool $has_display_name = false;

	/**
	 * {@inheritDoc}
	 */
	public function authorize(): bool
	{
		/** @var User|null $user */
		$user = Auth::user();

		// The directory manages the profile of an LDAP user, admins included:
		// they skip the user policy, which is where LDAP users are refused.
		if ($user?->is_ldap === true) {
			return false;
		}

		return Gate::check(UserPolicy::CAN_EDIT, [User::class]);
	}

	/**
	 * {@inheritDoc}
	 */
	public function rules(): array
	{
		if (!AuthServiceProvider::isBasicAuthEnabled()) {
			return [
				RequestAttribute::EMAIL_ATTRIBUTE => ['present', 'nullable', 'email:rfc', 'max:100'],
				RequestAttribute::DISPLAY_NAME_ATTRIBUTE => ['sometimes', 'nullable', 'string', 'max:200'],
			];
		}

		return [
			RequestAttribute::USERNAME_ATTRIBUTE => ['required', new UsernameRule(true)],
			RequestAttribute::PASSWORD_ATTRIBUTE => ['sometimes', 'confirmed', new PasswordRule(true)],
			RequestAttribute::OLD_PASSWORD_ATTRIBUTE => ['required', new PasswordRule(false), new CurrentPasswordRule()],
			RequestAttribute::EMAIL_ATTRIBUTE => ['present', 'nullable', 'email:rfc', 'max:100'],
			RequestAttribute::DISPLAY_NAME_ATTRIBUTE => ['sometimes', 'nullable', 'string', 'max:200'],
		];
	}

	/**
	 * {@inheritDoc}
	 */
	protected function processValidatedValues(array $values, array $files): void
	{
		$this->email = trim($values[RequestAttribute::EMAIL_ATTRIBUTE] ?? '');
		$this->email = $this->email === '' ? null : $this->email;

		$this->has_display_name = array_key_exists(RequestAttribute::DISPLAY_NAME_ATTRIBUTE, $values);
		$this->display_name = trim($values[RequestAttribute::DISPLAY_NAME_ATTRIBUTE] ?? '');
		$this->display_name = $this->display_name === '' ? null : $this->display_name;

		if (AuthServiceProvider::isBasicAuthEnabled()) {
			// If basic auth is enabled, we require the username.
			$this->password = $values[RequestAttribute::PASSWORD_ATTRIBUTE] ?? null;
			$this->username = trim($values[RequestAttribute::USERNAME_ATTRIBUTE] ?? '');
			$this->username = $this->username === '' ? null : $this->username;
		}
	}
}