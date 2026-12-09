<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace Database\Factories;

use App\Models\Person;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Person>
 */
class PersonFactory extends Factory
{
	protected $model = Person::class;

	/**
	 * @return array<string,mixed>
	 */
	public function definition(): array
	{
		return [
			'name' => fake()->name(),
			'user_id' => null,
			'is_searchable' => true,
			'representative_face_id' => null,
		];
	}

	public function not_searchable(): self
	{
		return $this->state(fn (): array => ['is_searchable' => false]);
	}

	public function linked_to(User $user): self
	{
		return $this->state(fn (): array => ['user_id' => $user->id]);
	}

	public function with_name(string $name): self
	{
		return $this->state(fn (): array => ['name' => $name]);
	}

	/**
	 * Birthdate as `YYYY-MM-DD`, or `YYYY` for a year-only birthdate (Feature 128).
	 */
	public function with_birthdate(string $birthdate): self
	{
		$is_year_only = strlen($birthdate) === 4;

		return $this->state(fn (): array => [
			'birthdate' => $is_year_only ? $birthdate . '-01-01' : $birthdate,
			'is_birthdate_year_only' => $is_year_only,
		]);
	}

	public function birthdate_hidden(): self
	{
		return $this->state(fn (): array => ['is_birthdate_hidden' => true]);
	}

	public function age_hidden(): self
	{
		return $this->state(fn (): array => ['is_age_hidden' => true]);
	}
}
