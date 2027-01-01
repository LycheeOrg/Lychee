<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2027 LycheeOrg.
 */

namespace Tests\Unit\Actions\SizeVariant;

use App\Actions\SizeVariant\UnnamedPaths;
use App\Enum\SizeVariantType;
use App\Enum\StorageDiskType;
use App\Models\Photo;
use App\Models\SizeVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\AbstractTestCase;

/**
 * Feature 136 (FR-136-09, NFR-136-02, S-136-16, ADR-136-01): of a list of
 * paths on a disk, those no size variant row names.
 */
class UnnamedPathsTest extends AbstractTestCase
{
	use DatabaseTransactions;

	public function testAPathNoRowNamesIsUnnamed(): void
	{
		self::assertSame(['nobody/names/this.jpg'], resolve(UnnamedPaths::class)->of(StorageDiskType::LOCAL, ['nobody/names/this.jpg']));
	}

	public function testAPathNamedAsShortPathOrAsWatermarkedCopyIsNamed(): void
	{
		$variant = $this->variantOfANewPhoto(SizeVariantType::MEDIUM);
		DB::table('size_variants')->where('id', '=', $variant->id)->update(['short_path_watermarked' => 'medium/wm/copy.jpg']);

		self::assertSame(['free.jpg'], resolve(UnnamedPaths::class)->of(StorageDiskType::LOCAL, [$variant->short_path, 'medium/wm/copy.jpg', 'free.jpg']));
	}

	public function testARowOnTheOtherDiskDoesNotNameThePath(): void
	{
		$variant = $this->variantOfANewPhoto(SizeVariantType::MEDIUM);
		self::assertSame(StorageDiskType::LOCAL, $variant->storage_disk);

		self::assertSame([$variant->short_path], resolve(UnnamedPaths::class)->of(StorageDiskType::S3, [$variant->short_path]));
	}

	public function testARowOfAnOlderVersionOrASoldRowDetachedFromItsPhotoNamesThePath(): void
	{
		$older = $this->variantOfANewPhoto(SizeVariantType::MEDIUM);
		DB::table('size_variants')->where('id', '=', $older->id)->update(['version' => 1]);
		$detached = $this->variantOfANewPhoto(SizeVariantType::ORIGINAL);
		DB::table('size_variants')->where('id', '=', $detached->id)->update(['photo_id' => null]);

		self::assertSame([], resolve(UnnamedPaths::class)->of(StorageDiskType::LOCAL, [$older->short_path, $detached->short_path]));
	}

	public function testEmptyAndRepeatedPathsAreGivenOnce(): void
	{
		self::assertSame(['a.jpg', 'b.jpg'], resolve(UnnamedPaths::class)->of(StorageDiskType::LOCAL, ['a.jpg', '', 'b.jpg', 'a.jpg']));
	}

	/** NFR-136-02: two queries per chunk of paths, never one per path. */
	public function testMoreThanOneChunkOfPathsTakesTwoQueriesPerChunk(): void
	{
		$paths = array_map(fn (int $i): string => 'nobody/' . $i . '.jpg', range(1, 1001));

		DB::flushQueryLog();
		DB::enableQueryLog();
		$unnamed = resolve(UnnamedPaths::class)->of(StorageDiskType::LOCAL, $paths);
		$queries = DB::getQueryLog();
		DB::disableQueryLog();

		self::assertSame($paths, $unnamed);
		self::assertCount(6, $queries);
	}

	private function variantOfANewPhoto(SizeVariantType $type): SizeVariant
	{
		$photo = Photo::factory()->owned_by(User::factory()->create())->create();

		return SizeVariant::query()->where('photo_id', '=', $photo->id)->where('type', '=', $type)->firstOrFail();
	}
}
