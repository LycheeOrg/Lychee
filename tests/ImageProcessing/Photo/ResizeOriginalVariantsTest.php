<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

/**
 * @noinspection PhpDocMissingThrowsInspection
 * @noinspection PhpUnhandledExceptionInspection
 */

namespace Tests\ImageProcessing\Photo;

use App\Actions\Photo\ResizeOriginal\ResizeOriginal;
use App\Actions\Photo\ResizeOriginal\ResizeSettings;
use App\Enum\ResizeStatus;
use App\Enum\SizeVariantType;
use App\Jobs\FileDeleterJob;
use App\Jobs\RecomputeAlbumSizeJob;
use App\Models\Photo;
use App\Models\SizeVariant;
use Illuminate\Support\Facades\Bus;
use Tests\Constants\TestConstants;
use Tests\Feature_v2\Base\BaseApiWithDataTest;
use Tests\Traits\UploadsPhotoModel;

/**
 * Feature 126 (FR-126-04, FR-126-07, Q-126-01 A, S-126-06): after a resize,
 * the variants the new original would not produce are deleted, the others
 * stay, and the album sizes are recomputed.
 */
class ResizeOriginalVariantsTest extends BaseApiWithDataTest
{
	use UploadsPhotoModel;

	private function resize(Photo $photo, int $long, int $short): ResizeStatus
	{
		$settings = new ResizeSettings(enabled: true, existing_enabled: true, max_long_edge: $long, max_short_edge: $short, update_checksum: false);

		return resolve(ResizeOriginal::class)->do($photo, $settings)->status;
	}

	/**
	 * @return SizeVariantType[]
	 */
	private static function types(Photo $photo): array
	{
		return SizeVariant::query()->where('photo_id', '=', $photo->id)->get()->map(fn (SizeVariant $v) => $v->type)->all();
	}

	public function testPrunesVariantsTheNewSizeWouldNotProduce(): void
	{
		// 6720 × 4480 with medium2x, medium, small2x, small, thumb2x, thumb (and placeholder when enabled).
		$photo = $this->uploadPhotoModel(TestConstants::SAMPLE_FILE_NIGHT_IMAGE);
		$before = self::types($photo);
		self::assertContains(SizeVariantType::MEDIUM2X, $before);
		Bus::fake([FileDeleterJob::class]);

		// 1000 × 667: below the medium2x, medium and small2x boxes, above small and thumb2x.
		self::assertSame(ResizeStatus::RESIZED, $this->resize($photo, 1000, 0));

		$expected = array_values(array_filter($before, fn (SizeVariantType $t): bool => !in_array($t, [SizeVariantType::MEDIUM2X, SizeVariantType::MEDIUM, SizeVariantType::SMALL2X], true)));
		self::assertEqualsCanonicalizing($expected, self::types($photo));
		Bus::assertDispatchedAfterResponse(FileDeleterJob::class);
		self::assertNull($photo->size_variants->getMedium2x());
	}

	public function testKeepsVariantsTheNewSizeStillProduces(): void
	{
		$photo = $this->uploadPhotoModel(TestConstants::SAMPLE_FILE_NIGHT_IMAGE);
		$before = self::types($photo);

		// 3240 × 2160: medium2x (box 3840 × 2160) is still produced, by its height.
		self::assertSame(ResizeStatus::RESIZED, $this->resize($photo, 3840, 2160));

		self::assertEqualsCanonicalizing($before, self::types($photo));
	}

	public function testAlbumSizesAreRecomputed(): void
	{
		$photo = $this->uploadPhotoModel(TestConstants::SAMPLE_FILE_PNG);
		Bus::fake([RecomputeAlbumSizeJob::class]);

		self::assertSame(ResizeStatus::RESIZED, $this->resize($photo, 200, 0));

		Bus::assertDispatched(RecomputeAlbumSizeJob::class, fn (RecomputeAlbumSizeJob $job): bool => $job->album_id === $this->album5->id);
	}

	public function testSkippedResizeTouchesNothing(): void
	{
		$photo = $this->uploadPhotoModel(TestConstants::SAMPLE_FILE_PNG);
		$before = self::types($photo);
		Bus::fake([RecomputeAlbumSizeJob::class, FileDeleterJob::class]);

		self::assertSame(ResizeStatus::SKIPPED, $this->resize($photo, 4000, 0));

		self::assertEqualsCanonicalizing($before, self::types($photo));
		Bus::assertNotDispatched(RecomputeAlbumSizeJob::class);
	}
}
