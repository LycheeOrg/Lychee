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

namespace Tests\Feature_v2\Maintenance;

use App\Enum\SizeVariantType;
use App\Models\Photo;
use App\Models\SizeVariant;
use Tests\Feature_v2\Base\BaseApiWithDataTest;

class GenSizeVariantsTest extends BaseApiWithDataTest
{
	public function testCheckIgnoresVideoWithoutPlaceholder(): void
	{
		$before = $this->countMissing(SizeVariantType::PLACEHOLDER);
		self::assertGreaterThan(0, $before);

		// `do` only processes images: a video must not be listed, or it would stay listed forever.
		$this->createVideo();

		self::assertSame($before, $this->countMissing(SizeVariantType::PLACEHOLDER));
	}

	public function testCheckIgnoresVideoPlaceholder(): void
	{
		$before = $this->countMissing(SizeVariantType::PLACEHOLDER);

		// A placeholder made from a video frame must not hide a missing image placeholder.
		$video = $this->createVideo();
		SizeVariant::factory()->for_photo($video)->type(SizeVariantType::PLACEHOLDER)->create();

		self::assertSame($before, $this->countMissing(SizeVariantType::PLACEHOLDER));
	}

	/** Feature 137, FR-137-12, S-137-14: a live video is never generated. */
	public function testTheLiveVideoTypeIsRefused(): void
	{
		$this->assertUnprocessable($this->actingAs($this->admin)->getJsonWithData('Maintenance::genSizeVariants', ['variant' => SizeVariantType::LIVE->value]));
		$this->assertUnprocessable($this->actingAs($this->admin)->postJson('Maintenance::genSizeVariants', ['variant' => SizeVariantType::LIVE->value]));
	}

	public function testGuest(): void
	{
		$response = $this->getJsonWithData('Maintenance::genSizeVariants', []);
		$this->assertUnprocessable($response);

		$response = $this->getJsonWithData('Maintenance::genSizeVariants', ['variant' => 5]);
		$this->assertUnauthorized($response);

		$response = $this->postJson('Maintenance::genSizeVariants');
		$this->assertUnprocessable($response);

		$response = $this->postJson('Maintenance::genSizeVariants', ['variant' => 5]);
		$this->assertUnauthorized($response);
	}

	public function testUser(): void
	{
		$response = $this->actingAs($this->userLocked)->getJsonWithData('Maintenance::genSizeVariants');
		$this->assertUnprocessable($response);

		$response = $this->actingAs($this->userLocked)->getJsonWithData('Maintenance::genSizeVariants', ['variant' => 5]);
		$this->assertForbidden($response);

		$response = $this->actingAs($this->userLocked)->postJson('Maintenance::genSizeVariants');
		$this->assertUnprocessable($response);

		$response = $this->actingAs($this->userLocked)->postJson('Maintenance::genSizeVariants', ['variant' => 5]);
		$this->assertForbidden($response);
	}

	public function testAdmin(): void
	{
		$response = $this->actingAs($this->admin)->getJsonWithData('Maintenance::genSizeVariants');
		$this->assertUnprocessable($response);

		$response = $this->actingAs($this->admin)->getJsonWithData('Maintenance::genSizeVariants', ['variant' => 5]);
		$this->assertOk($response);

		$response = $this->actingAs($this->admin)->getJsonWithData('Maintenance::genSizeVariants', ['variant' => 2]);
		$this->assertOk($response);
		self::assertEquals(0, $response->json());

		$response = $this->actingAs($this->admin)->postJson('Maintenance::genSizeVariants');
		$this->assertUnprocessable($response);

		$response = $this->actingAs($this->admin)->postJson('Maintenance::genSizeVariants', ['variant' => 5]);
		$this->assertNoContent($response);
	}

	private function countMissing(SizeVariantType $type): int
	{
		$response = $this->actingAs($this->admin)->getJsonWithData('Maintenance::genSizeVariants', ['variant' => $type->value]);
		$this->assertOk($response);

		return $response->json();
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
}