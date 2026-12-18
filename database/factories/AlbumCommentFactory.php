<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace Database\Factories;

use App\Models\Album;
use App\Models\AlbumComment;
use App\Models\Photo;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\AlbumComment>
 */
class AlbumCommentFactory extends Factory
{
	/**
	 * The name of the factory's corresponding model.
	 *
	 * @var class-string<AlbumComment>
	 */
	protected $model = AlbumComment::class;

	/**
	 * Define the model's default state: needs `in()` and `by()` or `byGuest()`.
	 *
	 * @return array<string, mixed>
	 */
	public function definition(): array
	{
		return [
			'photo_id' => null,
			'guest_name' => null,
			'content' => $this->faker->sentence(),
			'edited_at' => null,
		];
	}

	public function in(Album $album): static
	{
		return $this->state(fn (array $attributes): array => ['album_id' => $album->id]);
	}

	public function about(Photo $photo): static
	{
		return $this->state(fn (array $attributes): array => ['photo_id' => $photo->id]);
	}

	public function by(User $user): static
	{
		return $this->state(fn (array $attributes): array => ['user_id' => $user->id, 'guest_name' => null]);
	}

	public function byGuest(string $name = 'Visitor'): static
	{
		return $this->state(fn (array $attributes): array => ['user_id' => null, 'guest_name' => $name]);
	}
}
