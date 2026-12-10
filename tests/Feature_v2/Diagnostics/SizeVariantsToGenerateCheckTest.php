<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

/**
 * We don't care for unhandled exceptions in tests.
 * It is the nature of a test to throw an exception.
 * Without this suppression we had 100+ Linter warning in this file which
 * don't help anything.
 *
 * @noinspection PhpDocMissingThrowsInspection
 * @noinspection PhpUnhandledExceptionInspection
 */

namespace Tests\Feature_v2\Diagnostics;

use App\Actions\Diagnostics\Pipes\Checks\PlaceholderExistsCheck;
use App\Actions\Diagnostics\Pipes\Checks\SmallMediumExistsCheck;
use App\Contracts\DiagnosticPipe;
use App\DTO\DiagnosticData;
use App\Enum\SizeVariantType;
use App\Models\Photo;
use App\Models\SizeVariant;
use Tests\Feature_v2\Base\BaseApiWithDataTest;

/**
 * Only images get size variants from `lychee:generate_thumbs`,
 * so the diagnostics must not count videos on either side.
 */
class SizeVariantsToGenerateCheckTest extends BaseApiWithDataTest
{
	public function testPlaceholderCheckIgnoresVideoWithoutPlaceholder(): void
	{
		$before = $this->countFound(PlaceholderExistsCheck::class, PlaceholderExistsCheck::INFO_MSG_MISSING);
		self::assertGreaterThan(0, $before);

		$this->createVideo();

		self::assertSame($before, $this->countFound(PlaceholderExistsCheck::class, PlaceholderExistsCheck::INFO_MSG_MISSING));
	}

	public function testPlaceholderCheckIgnoresVideoPlaceholder(): void
	{
		$before = $this->countFound(PlaceholderExistsCheck::class, PlaceholderExistsCheck::INFO_MSG_MISSING);

		$video = $this->createVideo();
		SizeVariant::factory()->for_photo($video)->type(SizeVariantType::PLACEHOLDER)->create();

		self::assertSame($before, $this->countFound(PlaceholderExistsCheck::class, PlaceholderExistsCheck::INFO_MSG_MISSING));
	}

	public function testSmallCheckIgnoresVideoSmall(): void
	{
		$small_msg = str_replace('%s', SizeVariantType::SMALL->name(), SmallMediumExistsCheck::INFO_MSG);
		self::assertSame(0, $this->countFound(SmallMediumExistsCheck::class, $small_msg));

		// A small made from a video frame must not hide an image missing its small.
		$video = $this->createVideo();
		SizeVariant::factory()->for_photo($video)->type(SizeVariantType::SMALL)->create();
		$this->createWithOriginalOnly();

		self::assertSame(1, $this->countFound(SmallMediumExistsCheck::class, $small_msg));
	}

	private function createVideo(): Photo
	{
		return $this->createWithOriginalOnly(['mime_type' => 'video/mp4']);
	}

	/**
	 * @param array<string,mixed> $attributes
	 */
	private function createWithOriginalOnly(array $attributes = []): Photo
	{
		$photo = Photo::factory()->owned_by($this->admin)->create($attributes);
		// The factory's without_size_variants() flag is not seen by its afterCreating() hook: clear the variants instead.
		SizeVariant::query()->where('photo_id', '=', $photo->id)->delete();
		SizeVariant::factory()->for_photo($photo)->type(SizeVariantType::ORIGINAL)->create();

		return $photo;
	}

	/**
	 * Runs the pipe and returns the number in its message matching $format, 0 if it reports none.
	 *
	 * @param class-string<DiagnosticPipe> $pipe
	 */
	private function countFound(string $pipe, string $format): int
	{
		$data = [];
		/** @var DiagnosticData[] $result */
		$result = resolve($pipe)->handle($data, fn (array $data): array => $data);

		$pattern = '/^' . str_replace('%d', '(\\d+)', preg_quote($format, '/')) . '$/';
		foreach ($result as $entry) {
			if ($entry->from === $pipe && preg_match($pattern, $entry->message, $matches) === 1) {
				return intval($matches[1]);
			}
		}

		return 0;
	}
}
