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

namespace Tests\Feature_v2;

use App\Actions\Photo\LiveVideo;
use App\Enum\SizeVariantType;
use App\Enum\StorageDiskType;
use App\Models\Photo;
use Illuminate\Support\Facades\DB;
use Tests\Feature_v2\Base\BaseApiWithDataTest;

/**
 * Feature 137 (FR-137-01): a photo has at most one live video, whoever
 * attaches it and whatever they had loaded.
 */
class LiveVideoAttachTest extends BaseApiWithDataTest
{
	/** Two writers that both read the photo before either attached: the second updates the row of the first. */
	public function testASecondWriterWithAStalePhotoUpdatesTheSameRow(): void
	{
		$first = Photo::query()->with('size_variants')->findOrFail($this->photo1->id);
		$second = Photo::query()->with('size_variants')->findOrFail($this->photo1->id);
		$live_video = resolve(LiveVideo::class);

		$row = $live_video->attach($first, 'original/ab/cd/one.mov', StorageDiskType::LOCAL, 10, str_repeat('a', 40));
		$again = $live_video->attach($second, 'original/ab/cd/two.mov', StorageDiskType::LOCAL, 20, str_repeat('b', 40));

		self::assertSame($row->id, $again->id);
		self::assertSame($again->id, $second->size_variants->getLive()?->id);
		$rows = DB::table('size_variants')->where('photo_id', '=', $this->photo1->id)->where('type', '=', SizeVariantType::LIVE->value)->get();
		self::assertCount(1, $rows);
		self::assertSame(['original/ab/cd/two.mov', 20], [$rows[0]->short_path, (int) $rows[0]->filesize]);
		self::assertSame(str_repeat('b', 40), DB::table('photo_version_checksums')->where('size_variant_id', '=', $row->id)->value('checksum'));
	}

	/** The live video takes the dimensions the original has now, not those the caller loaded before a rotation or a resize. */
	public function testTheDimensionsAreThoseOfTheOriginalAsItIsNow(): void
	{
		$stale = Photo::query()->with('size_variants')->findOrFail($this->photo1->id);
		DB::table('size_variants')->where('photo_id', '=', $this->photo1->id)->where('type', '=', SizeVariantType::ORIGINAL->value)->update(['width' => 111, 'height' => 222, 'ratio' => 0.5]);

		$live = resolve(LiveVideo::class)->attach($stale, 'original/ab/cd/one.mov', StorageDiskType::LOCAL, 10, str_repeat('a', 40));

		self::assertSame([111, 222, 0.5], [$live->width, $live->height, $live->ratio]);
	}
}
