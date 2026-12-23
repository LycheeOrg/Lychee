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
use App\Actions\Photo\Versions\VersionChecksums;
use App\Enum\SizeVariantType;
use App\Enum\StorageDiskType;
use App\Models\Photo;
use App\Models\SizeVariant;
use Illuminate\Support\Facades\DB;
use Tests\Feature_v2\Base\BaseApiWithDataTest;

/**
 * Feature 137 (FR-137-01): a photo has at most one live video, whoever
 * attaches it and whatever they had loaded. FR-137-13: the video of a still
 * uploaded after it is the row that was the video photo's original.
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

	/** FR-137-13, S-137-16: the row handed over keeps its id, path, disk, size and hash; its photo, type and dimensions change. */
	public function testAdoptHandsTheOriginalRowOfTheVideoPhotoOver(): void
	{
		$still = Photo::query()->with('size_variants')->findOrFail($this->photo1->id);
		$video = Photo::query()->with('size_variants')->findOrFail($this->photo2->id);
		$row = $this->originalRowOf($video->id);
		DB::table('size_variants')->where('id', '=', $row->id)->update(['storage_disk' => StorageDiskType::S3->value, 'filesize' => 1234]);
		resolve(VersionChecksums::class)->record(SizeVariant::query()->findOrFail($row->id), str_repeat('c', 40), str_repeat('c', 40));
		$still_original = $this->originalRowOf($still->id);

		$live = resolve(LiveVideo::class)->adopt($still, $video);

		self::assertSame($row->id, $live?->id);
		$after = DB::table('size_variants')->where('id', '=', $row->id)->sole();
		self::assertSame(
			[$still->id, SizeVariantType::LIVE->value, StorageDiskType::S3->value, $row->short_path, 1234, 0],
			[$after->photo_id, (int) $after->type, $after->storage_disk, $after->short_path, (int) $after->filesize, (int) $after->version]
		);
		self::assertSame([(int) $still_original->width, (int) $still_original->height], [(int) $after->width, (int) $after->height]);
		self::assertSame([str_repeat('c', 40)], DB::table('photo_version_checksums')->where('size_variant_id', '=', $row->id)->pluck('checksum')->all());
		// Both photos see what was written.
		self::assertSame($row->id, $still->size_variants->getLive()?->id);
		self::assertNull($video->size_variants->getOriginal());
	}

	/** FR-137-13, S-137-18: a still that has a live video of its own is not paired, and the video photo keeps its original. */
	public function testAdoptLeavesAStillThatHasItsOwnLiveVideo(): void
	{
		$still = Photo::query()->with('size_variants')->findOrFail($this->photo1->id);
		$video = Photo::query()->with('size_variants')->findOrFail($this->photo2->id);
		$live_video = resolve(LiveVideo::class);
		$own = $live_video->attach($still, 'original/ab/cd/own.mov', StorageDiskType::LOCAL, 10, str_repeat('a', 40));
		$row = $this->originalRowOf($video->id);

		self::assertNull($live_video->adopt($still, $video));

		self::assertSame([$own->id], DB::table('size_variants')->where('photo_id', '=', $still->id)->where('type', '=', SizeVariantType::LIVE->value)->pluck('id')->all());
		self::assertSame('original/ab/cd/own.mov', DB::table('size_variants')->where('id', '=', $own->id)->value('short_path'));
		self::assertEquals($row, $this->originalRowOf($video->id));
	}

	/** FR-137-13: a video photo whose original is not there (being written) has nothing to hand over. */
	public function testAdoptHandsNothingOverWithoutAnOriginal(): void
	{
		$still = Photo::query()->with('size_variants')->findOrFail($this->photo1->id);
		$video = Photo::query()->with('size_variants')->findOrFail($this->photo2->id);
		DB::table('size_variants')->where('photo_id', '=', $video->id)->where('type', '=', SizeVariantType::ORIGINAL->value)->delete();

		self::assertNull(resolve(LiveVideo::class)->adopt($still, $video));
		self::assertSame(0, DB::table('size_variants')->where('photo_id', '=', $still->id)->where('type', '=', SizeVariantType::LIVE->value)->count());
	}

	/** FR-137-13, S-137-17: when adopt() throws, nothing was handed over, a failed reload of the photos included. */
	public function testAFailedReloadRollsTheHandOverBack(): void
	{
		$still = (new class() extends Photo {
			protected $table = 'photos';

			public function load($relations)
			{
				throw new \RuntimeException('reload failed');
			}
		})->newQuery()->findOrFail($this->photo1->id);
		$video = Photo::query()->with('size_variants')->findOrFail($this->photo2->id);
		$row = $this->originalRowOf($video->id);

		try {
			resolve(LiveVideo::class)->adopt($still, $video);
			self::fail('The reload was expected to fail.');
		} catch (\RuntimeException $e) {
			self::assertSame('reload failed', $e->getMessage());
		}

		self::assertSame(
			[[$video->id, SizeVariantType::ORIGINAL->value]],
			DB::table('size_variants')->where('id', '=', $row->id)->get()->map(fn (object $after): array => [$after->photo_id, (int) $after->type])->all()
		);
		self::assertSame(0, DB::table('size_variants')->where('photo_id', '=', $this->photo1->id)->where('type', '=', SizeVariantType::LIVE->value)->count());
	}

	private function originalRowOf(string $photo_id): object
	{
		return DB::table('size_variants')->where('photo_id', '=', $photo_id)->where('type', '=', SizeVariantType::ORIGINAL->value)->where('version', '=', SizeVariant::CURRENT_VERSION)->sole();
	}
}
