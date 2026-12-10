<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace Database\Factories;

use App\Models\AccessPermission;
use App\Models\Album;
use App\Models\User;
use App\Models\UserGroup;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\AccessPermission>
 */
class AccessPermissionFactory extends Factory
{
	/**
	 * The name of the factory's corresponding model.
	 *
	 * @var class-string<AccessPermission>
	 */
	protected $model = AccessPermission::class;

	/**
	 * Define the model's default state.
	 *
	 * @return array<string, mixed>
	 */
	public function definition(): array
	{
		return
		[
			'is_link_required' => true,
			'grants_full_photo_access' => false,
			'grants_download' => false,
			'grants_upload' => false,
			'grants_edit' => false,
			'grants_delete' => false,
			'grants_move' => false,
		];
	}

	/**
	 * Make the AccessPermission public (i.e., not tied to any user or user group).
	 * However, by default, it still requires a link to access. Use ->visible() to
	 * make it actually visible in listings.
	 *
	 * This has an impact on how thumbs are computed.
	 */
	public function public(): static
	{
		return $this->state(function (array $attributes): array {
			return [
				'user_id' => null,
				'user_group_id' => null,
			];
		});
	}

	public function locked(): static
	{
		return $this->state(function (array $attributes): array {
			return [
				'password' => Hash::make('password'),
			];
		});
	}

	public function for_user(User $user): static
	{
		return $this->state(function (array $attributes) use ($user): array {
			return [
				'user_id' => $user->id,
				'user_group_id' => null,
			];
		})->afterCreating(function (AccessPermission $perm): void {
			$perm->load('album', 'user', 'user_group');
		});
	}

	public function for_user_group(UserGroup $userGroup): static
	{
		return $this->state(function (array $attributes) use ($userGroup): array {
			return [
				'user_id' => null,
				'user_group_id' => $userGroup->id,
			];
		})->afterCreating(function (AccessPermission $perm): void {
			$perm->load('album', 'user', 'user_group');
		});
	}

	public function grants_edit(): static
	{
		return $this->state(function (array $attributes): array {
			return [
				'grants_edit' => true,
			];
		});
	}

	public function grants_delete(): static
	{
		return $this->state(function (array $attributes): array {
			return [
				'grants_delete' => true,
			];
		});
	}

	public function grants_move(): static
	{
		return $this->state(function (array $attributes): array {
			return [
				'grants_move' => true,
			];
		});
	}

	public function grants_upload(): static
	{
		return $this->state(function (array $attributes): array {
			return [
				'grants_upload' => true,
			];
		});
	}

	public function grants_download(): static
	{
		return $this->state(function (array $attributes): array {
			return [
				'grants_download' => true,
			];
		});
	}

	public function grants_full_photo(): static
	{
		return $this->state(function (array $attributes): array {
			return [
				'grants_full_photo_access' => true,
			];
		});
	}

	/**
	 * Make the AccessPermission not require a link: actually visible in listings.
	 */
	public function visible(): static
	{
		return $this->state(function (array $attributes): array {
			return [
				'is_link_required' => false,
			];
		});
	}

	public function for_album(Album $album): static
	{
		return $this->state(function (array $attributes) use ($album): array {
			return [
				'base_album_id' => $album->id,
			];
		})->afterCreating(function (AccessPermission $perm): void {
			$perm->load('album', 'user', 'user_group');
		});
	}
}