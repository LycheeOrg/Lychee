<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace Database\Factories;

use App\Enum\UserGroupRole;
use App\Enum\UserSharedAlbumsVisibility;
use App\Enum\UserUploadTrustLevel;
use App\Models\User;
use App\Models\UserGroup;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\User>
 */
class UserFactory extends Factory
{
	/**
	 * The name of the factory's corresponding model.
	 *
	 * @var class-string<User>
	 */
	protected $model = User::class;

	/**
	 * Define the model's default state.
	 *
	 * @return array<string,mixed>
	 */
	public function definition(): array
	{
		// Faker's unique() only lasts one test, while the shared fixtures (ADR-120-02)
		// stay committed for the whole process: the suffix keeps both columns unique.
		$suffix = Str::lower(Str::random(6));

		return [
			'username' => $this->faker->unique()->name() . ' ' . $suffix,
			'password' => '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', // password
			'may_administrate' => false,
			'may_upload' => false,
			'may_share' => false,
			'may_edit' => false,
			'may_use_mcp' => false,
			'email' => $suffix . '.' . $this->faker->unique()->email(),
			'token' => null,
			'is_ldap' => false,
			'remember_token' => null,
			'may_edit_own_settings' => true,
			'shared_albums_visibility' => UserSharedAlbumsVisibility::DEFAULT->value,
			'upload_trust_level' => UserUploadTrustLevel::TRUSTED->value,
		];
	}

	/**
	 * Indicate that user is Admin.
	 */
	public function may_administrate(): static
	{
		return $this->state(fn (array $attributes): array => [
			'may_administrate' => true,
		]);
	}

	/**
	 * Indicate that the user has upload rights, hence share and edit rights (FR-118-22).
	 */
	public function may_upload(): static
	{
		return $this->state(fn (array $attributes): array => [
			'may_upload' => true,
			'may_share' => true,
			'may_edit' => true,
		]);
	}

	/**
	 * Indicate that the user may share their albums (Feature 118).
	 */
	public function may_share(): static
	{
		return $this->state(fn (array $attributes): array => [
			'may_share' => true,
		]);
	}

	/**
	 * Indicate that the user may edit their own content (Feature 118).
	 */
	public function may_edit(): static
	{
		return $this->state(fn (array $attributes): array => [
			'may_edit' => true,
		]);
	}

	/**
	 * Indicates the user is locked.
	 */
	public function locked(): static
	{
		return $this->state(fn (array $attributes): array => ['may_edit_own_settings' => false]);
	}

	/**
	 * Assign the user to a given group with a specific role when creating.
	 */
	public function with_group(UserGroup $group, UserGroupRole $role = UserGroupRole::MEMBER): static
	{
		return $this->afterCreating(function (User $user) use ($group, $role): void {
			$user->user_groups()->attach($group, ['role' => $role]);
		});
	}
}
