<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Oauth;

use App\Actions\User\Create;
use App\Enum\OauthProvidersType;
use App\Exceptions\Internal\LycheeInvalidArgumentException;
use App\Exceptions\Internal\LycheeLogicException;
use App\Exceptions\UnauthorizedException;
use App\Models\OauthCredential;
use App\Models\User;
use App\Repositories\ConfigManager;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;
use Laravel\Socialite\Contracts\User as ContractsUser;
use Laravel\Socialite\Facades\Socialite;

/**
 * @codeCoverageIgnore
 * This code is untestable as it is tightly coupled with the Socialite facade.
 */
class Oauth
{
	public const OAUTH_REGISTER = 'register';

	public function __construct(
		private readonly ConfigManager $config_manager,
		private readonly Create $create,
	) {
	}

	/**
	 * Provide a valid provider Enum from string.
	 *
	 * @param string $provider
	 *
	 * @return OauthProvidersType
	 *
	 * @throws LycheeInvalidArgumentException
	 */
	public function validateProviderOrDie(string $provider): OauthProvidersType
	{
		$provider_enum = OauthProvidersType::tryFrom($provider);
		if ($provider_enum === null) {
			throw new LycheeInvalidArgumentException('unkown Oauth provider type');
		}

		return $provider_enum;
	}

	/**
	 * Authenticate and redirect.
	 *
	 * @param OauthProvidersType $provider
	 *
	 * @return bool
	 */
	public function authenticateOrDie(OauthProvidersType $provider): bool
	{
		/** @var ContractsUser */
		$user = $this->getUserFromOauth($provider);

		$credential = $this->fetchAssociatedUserFromDB($provider, $user->getId());

		if ($credential !== null) {
			Auth::login($credential->user);

			return true;
		}

		if (!$this->config_manager->getValueAsBool('oauth_create_user_on_first_attempt')) {
			throw new UnauthorizedException('User not found!');
		}

		if (User::query()->where('username', '=', $this->determineUsername($user))
			->when(
				$user->getEmail() !== null && $user->getEmail() !== '',
				fn ($q) => $q->orWhere('email', '=', $user->getEmail())
			)->exists()) {
			throw new UnauthorizedException('User already exists!');
		}

		$new_user = $this->create->do(
			username: $this->determineUsername($user),
			email: $user->getEmail(),
			password: strtr(base64_encode(random_bytes(8)), '+/', '-_'),
			may_upload: $this->config_manager->getValueAsBool('grant_new_user_upload_rights'),
			may_edit_own_settings: $this->config_manager->getValueAsBool('grant_new_user_modification_rights'),
			may_share: $this->config_manager->getValueAsBool('grant_new_user_share_rights'),
			may_edit: $this->config_manager->getValueAsBool('grant_new_user_edit_rights'));

		Auth::login($new_user);

		$this->saveOauth(
			provider: $provider,
			authed_user_id: $new_user->id,
			oauth_id: $user->getId());

		return true;
	}

	/**
	 * Determines the username of an OAuth-authenticated user.
	 * In priority order, prefers: nickname, name, email, ID.
	 *
	 * @param ContractsUser $user
	 *
	 * @return string
	 */
	private function determineUsername(ContractsUser $user): string
	{
		foreach ([$user->getNickname(), $user->getName(), $user->getEmail()] as $candidate) {
			if ($candidate !== null && $candidate !== '') {
				return $candidate;
			}
		}

		return $user->getId();
	}

	/**
	 * Get the user from the driver.
	 *
	 * @param OauthProvidersType $provider
	 *
	 * @return ContractsUser
	 */
	private function getUserFromOauth(OauthProvidersType $provider): ContractsUser
	{
		return Socialite::driver($provider->value)->user();
	}

	/**
	 * Fetch the Oauth credential and user associated.
	 *
	 * @param OauthProvidersType $provider Oauth provider
	 * @param string             $user_id  to fetch with
	 *
	 * @return OauthCredential|null credential if found
	 */
	private function fetchAssociatedUserFromDB(OauthProvidersType $provider, string $user_id): OauthCredential|null
	{
		return OauthCredential::query()
			->with(['user'])
			->where('token_id', '=', $user_id)
			->where('provider', '=', $provider)
			->first();
	}

	/**
	 * Authenticate and redirect.
	 *
	 * @param OauthProvidersType $provider
	 *
	 * @return true
	 */
	public function registerOrDie(OauthProvidersType $provider): true
	{
		if (Session::get($provider->value) !== self::OAUTH_REGISTER) {
			throw new UnauthorizedException('Registration attempted but not authorized.');
		}

		$user = Socialite::driver($provider->value)->user();

		/** @var User $authed_user */
		$authed_user = Auth::user();

		$count_existing = OauthCredential::query()
			->where('provider', '=', $provider)
			->where('user_id', '=', $authed_user->id)
			->count();
		if ($count_existing > 0) {
			throw new LycheeLogicException('Oauth credential for that provider already exists.');
		}

		$this->saveOauth(
			provider: $provider,
			authed_user_id: $authed_user->id,
			oauth_id: $user->getId());

		return true;
	}

	/**
	 * Save a credential for a user.
	 *
	 * @param OauthProvidersType $provider       of credential
	 * @param int                $authed_user_id user ID already existing in the database
	 * @param string             $oauth_id       oauth id on the Oauth server side
	 *
	 * @return void
	 */
	private function saveOauth(OauthProvidersType $provider, int $authed_user_id, #[\SensitiveParameter] string $oauth_id): void
	{
		$credential = OauthCredential::create([
			'provider' => $provider,
			'user_id' => $authed_user_id,
			'token_id' => $oauth_id,
		]);
		$credential->save();
	}
}