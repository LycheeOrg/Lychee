<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace Database\Factories;

use App\Models\UserGroup;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<UserGroup>
 */
class UserGroupFactory extends Factory
{
	/**
	 * The name of the factory's corresponding model.
	 *
	 * @var class-string<UserGroup>
	 */
	protected $model = UserGroup::class;

	public function definition(): array
	{
		// Faker's unique() only lasts one test, while the shared fixtures (ADR-120-02)
		// stay committed for the whole process: the suffix keeps the name unique.
		return [
			'name' => $this->faker->unique()->word() . ' ' . Str::lower(Str::random(6)),
			'description' => $this->faker->sentence(),
		];
	}
}
