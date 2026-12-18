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

namespace Tests\ImageProcessing\Photo;

use App\Enum\SizeVariantType;
use App\Models\Album;
use App\Models\Configs;
use App\Models\SizeVariant;
use Illuminate\Support\Facades\DB;
use Tests\Constants\TestConstants;
use Tests\Feature_v2\Base\BaseApiWithDataTest;
use Tests\Traits\RequirePro;
use Tests\Traits\RequiresImageHandler;

/**
 * Feature 134 (FR-134-05, Q-134-01, S-134-11, S-134-12): the RAW variant
 * stays current when the new version has none. HEIC is a convertible RAW
 * format: it is stored as RAW next to a JPEG original.
 */
class PhotoVersionRawTest extends BaseApiWithDataTest
{
	use RequirePro;
	use RequiresImageHandler;

	private Album $album;

	protected function setUp(): void
	{
		parent::setUp();
		$this->setUpRequiresImagick();
		$this->requirePro();
		Configs::set('photo_versioning_enabled', '1');
		$this->album = Album::factory()->as_root()->owned_by($this->userMayUpload1)->create();
	}

	protected function tearDown(): void
	{
		Configs::set('photo_versioning_enabled', '0');
		$this->resetPro();
		$this->tearDownRequiresImageHandler();
		parent::tearDown();
	}

	public function testAnExportKeepsTheRawCurrent(): void
	{
		$photo_id = $this->uploadFirst();
		$raw = $this->variantOf($photo_id, SizeVariantType::RAW, 0);
		$converted = $this->variantOf($photo_id, SizeVariantType::ORIGINAL, 0);

		$this->uploadNamed(TestConstants::SAMPLE_FILE_MONGOLIA_IMAGE, 'DSC1.jpg');

		self::assertSame([$photo_id], $this->photoIds());
		self::assertSame($raw->id, $this->variantOf($photo_id, SizeVariantType::RAW, 0)->id);
		self::assertSame($converted->id, $this->variantOf($photo_id, SizeVariantType::ORIGINAL, 1)->id);
		self::assertSame(1280, $this->variantOf($photo_id, SizeVariantType::ORIGINAL, 0)->width);
		self::assertSame(0, SizeVariant::allVersions()->where('photo_id', '=', $photo_id)->where('version', '=', 1)->where('type', '=', SizeVariantType::RAW)->count());
	}

	public function testANewRawShiftsTheCurrentOne(): void
	{
		$photo_id = $this->uploadFirst();
		$raw = $this->variantOf($photo_id, SizeVariantType::RAW, 0);

		$this->uploadNamed(TestConstants::SAMPLE_FILE_HEIF, 'DSC1.heic');

		self::assertSame([$photo_id], $this->photoIds());
		self::assertSame($raw->id, $this->variantOf($photo_id, SizeVariantType::RAW, 1)->id);
		self::assertNotSame($raw->id, $this->variantOf($photo_id, SizeVariantType::RAW, 0)->id);
	}

	private function uploadFirst(): string
	{
		$this->uploadNamed(TestConstants::SAMPLE_FILE_HEIC, 'DSC1.heic');
		$ids = $this->photoIds();
		self::assertCount(1, $ids);
		$raw = SizeVariant::query()->where('photo_id', '=', $ids[0])->where('type', '=', SizeVariantType::RAW)->first();
		if ($raw === null) {
			self::markTestSkipped('This ImageMagick cannot convert HEIC: no RAW variant to version.');
		}

		return $ids[0];
	}

	private function uploadNamed(string $sample, string $name): void
	{
		$this->assertCreated($this->actingAs($this->userMayUpload1)->upload('Photo', filename: $sample, album_id: $this->album->id, file_name: $name));
	}

	/**
	 * @return string[]
	 */
	private function photoIds(): array
	{
		return DB::table('photo_album')->where('album_id', '=', $this->album->id)->pluck('photo_id')->all();
	}

	private function variantOf(string $photo_id, SizeVariantType $type, int $version): SizeVariant
	{
		return SizeVariant::allVersions()->where('photo_id', '=', $photo_id)->where('type', '=', $type)->where('version', '=', $version)->firstOrFail();
	}
}
