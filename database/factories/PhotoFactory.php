<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace Database\Factories;

use App\Enum\SizeVariantType;
use App\Models\Album;
use App\Models\Palette;
use App\Models\Photo;
use App\Models\PhotoVersionChecksum;
use App\Models\SizeVariant;
use App\Models\Statistics;
use App\Models\Tag;
use App\Services\BucketKeys;
use App\Services\MonthDayKey;
use Database\Factories\Traits\OwnedBy;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\DB;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Photo>
 */
class PhotoFactory extends Factory
{
	use OwnedBy;

	private bool $with_size_variants = true;

	/**
	 * The name of the factory's corresponding model.
	 *
	 * @var class-string<Photo>
	 */
	protected $model = Photo::class;

	/**
	 * Define the model's default state.
	 *
	 * @return array<string,mixed>
	 */
	public function definition(): array
	{
		$now = now();

		return [
			'title' => 'CR_' . fake()->numerify('####'),
			'description' => null,
			'owner_id' => 1,
			'mime_type' => 'image/jpeg',
			'iso' => '100',
			'aperture' => 'f/2',
			'make' => 'Canon',
			'model' => 'Canon EOS R',
			'lens' => 'EF200mm f/2L IS',
			'shutter' => '1/320 s',
			'focal' => '200mm',
			'initial_taken_at' => $now,
			'taken_at_orig_tz' => null,
			'taken_at' => $now,
			'initial_taken_at_orig_tz' => null,
			'is_highlighted' => false,
			'is_validated' => true,
			'license' => 'none',
			'rating_avg' => null,
			'created_at' => now(),
			'updated_at' => now(),
		];
	}

	/**
	 * Indicate that the user is suspended.
	 */
	public function without_size_variants(): static
	{
		$this->with_size_variants = false;

		return $this;
	}

	public function with_palette(): static
	{
		return $this->afterCreating(function (Photo $photo): void {
			Palette::factory()->with_colour_1(0xFF0000)
				->with_colour_2(0x00FF00)
				->with_colour_3(0x0000FF)
				->with_colour_4(0xFFFF00)
				->with_colour_5(0xFF00FF)
				->create(['photo_id' => $photo->id]);
			$photo->fresh();
			$photo->load('palette');
		});
	}

	/**
	 * Set a bunch of GPS coordinates (in Netherlands).
	 */
	public function with_GPS_coordinates(): self
	{
		return $this->state(fn (array $attributes): array => [
			'latitude' => '51.81738000',
			'longitude' => '5.86694306',
			'altitude' => '83.1000',
			'initial_latitude' => '51.81738000',
			'initial_longitude' => '5.86694306',
			'initial_altitude' => '83.1000',
		]);
	}

	/**
	 * Set a bunch of GPS coordinates (in Netherlands).
	 */
	public function with_subGPS_coordinates(): self
	{
		return $this->state(fn (array $attributes): array => [
			'latitude' => '-51.81738000',
			'longitude' => '-5.86694306',
			'altitude' => '83.1000',
			'initial_latitude' => '-51.81738000',
			'initial_longitude' => '-5.86694306',
			'initial_altitude' => '83.1000',
		]);
	}

	/**
	 * Define tags for that picture.
	 *
	 * @param array<int,Tag> $tags
	 */
	public function with_tags(array $tags): self
	{
		return $this->afterCreating(function (Photo $photo) use ($tags): void {
			foreach ($tags as $tag) {
				if (!$tag instanceof Tag) {
					throw new \TypeError('Expected Tag instance, got ' . gettype($tag));
				}
				$photo->tags()->attach($tag);
			}
		});
	}

	/**
	 * Set a bunch of GPS coordinates (in Netherlands).
	 */
	public function in(Album $album): self
	{
		return $this->hasAttached([$album])->afterCreating(function (Photo $photo) use ($album): void {
			// Feature 129: a photo created highlighted is highlighted in that album.
			if ($photo->is_highlighted) {
				DB::table('photo_album')->where('photo_id', '=', $photo->id)->where('album_id', '=', $album->id)->update(['is_highlighted' => true]);
			}
			$photo->load('albums', 'owner');
		});
	}

	/**
	 * define checksum for that picture.
	 */
	public function with_checksum(string $checksum): self
	{
		// Feature 136: the hashes are a row of the original size variant, created in `configure()`.
		return $this->afterCreating(function (Photo $photo) use ($checksum): void {
			PhotoVersionChecksum::query()
				->whereIn('size_variant_id', SizeVariant::query()->where('photo_id', '=', $photo->id)->where('type', '=', SizeVariantType::ORIGINAL)->select('id'))
				->update(['checksum' => $checksum, 'original_checksum' => $checksum]);
			$photo->unsetRelation('size_variants');
			$photo->load('size_variants');
		});
	}

	/**
	 * define title for that picture.
	 */
	public function with_title(string $title): self
	{
		return $this->state(fn (array $attributes): array => [
			'title' => $title,
		]);
	}

	/**
	 * Configure the model factory.
	 * We create 7 random Size Variants and the associated statistics model.
	 */
	public function configure(): self
	{
		return $this->afterMaking(function (Photo $photo): void {
			// Row-intrinsic bucket keys (FR-092-01, FR-092-02) and the On
			// This Day key (FR-106-01), as every write path assigns them.
			$photo->taken_key = BucketKeys::takenKey($photo->taken_at);
			$photo->title_date_key = BucketKeys::titleDateKey($photo->title);
			$photo->month_day_key = MonthDayKey::of($photo->taken_at, $photo->created_at ?? now());
		})->afterCreating(function (Photo $photo): void {
			Statistics::factory()->with_photo($photo->id)->create();
			$photo->fresh();

			// Creates the size variants
			if ($this->with_size_variants) {
				SizeVariant::factory()->count(7)->allSizeVariants()->create(['photo_id' => $photo->id]);
				$original = SizeVariant::query()->where('photo_id', '=', $photo->id)->where('type', '=', SizeVariantType::ORIGINAL)->first();
				if ($original !== null) {
					PhotoVersionChecksum::query()->create([
						'size_variant_id' => $original->id,
						'checksum' => $this->faker->sha1(),
						'original_checksum' => $this->faker->sha1(),
					]);
				}
				$photo->fresh();
				$photo->load('size_variants');
			}

			$photo->load('palette');
			$photo->load('tags');
			$photo->load('statistics');

			// Reset the value if it was disabled.
			$this->with_size_variants = true;
		});
	}
}
