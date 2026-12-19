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

namespace Tests\Precomputing\SizeComputations;

use App\Actions\Statistics\Spaces;
use App\DTO\SizeVariantSpace;
use App\Enum\SizeVariantType;
use App\Jobs\RecomputeAlbumSizeJob;
use App\Models\Album;
use App\Models\AlbumSizeStatistics;
use App\Models\Photo;
use App\Models\SizeVariant;
use App\Models\User;
use Tests\Precomputing\Base\BasePrecomputingTest;

/**
 * Feature 134 (FR-134-12, Q-134-09, S-134-28): older versions use disk space
 * and count wherever storage is shown, quota included.
 */
class VersionStorageFiguresTest extends BasePrecomputingTest
{
	private const OLDER_SIZE = 1_234_567;

	public function testAlbumSizeStatisticsCountOlderVersions(): void
	{
		$user = User::factory()->create();
		$album = Album::factory()->as_root()->owned_by($user)->create();
		$photo = Photo::factory()->owned_by($user)->create();
		$photo->albums()->attach($album->id);
		$current = SizeVariant::query()->where('photo_id', '=', $photo->id)->where('type', '=', SizeVariantType::ORIGINAL)->firstOrFail();
		SizeVariant::factory()->for_photo($photo)->type(SizeVariantType::ORIGINAL)->version(1)->with_size(self::OLDER_SIZE)->create();

		new RecomputeAlbumSizeJob($album->id, propagate_to_parent: false)->handle();

		self::assertSame($current->filesize + self::OLDER_SIZE, AlbumSizeStatistics::findOrFail($album->id)->size_original);
	}

	public function testUnsortedSpaceCountsOlderVersions(): void
	{
		$user = User::factory()->create();
		$photo = Photo::factory()->owned_by($user)->create();
		$current = SizeVariant::query()->where('photo_id', '=', $photo->id)->where('type', '=', SizeVariantType::ORIGINAL)->firstOrFail();
		SizeVariant::factory()->for_photo($photo)->type(SizeVariantType::ORIGINAL)->version(1)->with_size(self::OLDER_SIZE)->create();

		$original = resolve(Spaces::class)->getSpacePerSizeVariantTypePerUser($user->id)
			->first(fn (SizeVariantSpace $space): bool => $space->type === SizeVariantType::ORIGINAL);

		self::assertNotNull($original);
		self::assertSame($current->filesize + self::OLDER_SIZE, $original->size);
	}
}
