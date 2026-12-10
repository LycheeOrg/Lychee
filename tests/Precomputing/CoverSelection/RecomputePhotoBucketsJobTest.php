<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace Tests\Precomputing\CoverSelection;

use App\Enum\TimelinePhotoGranularity;
use App\Events\PhotoBucketsRecomputed;
use App\Jobs\RecomputePhotoBucketsJob;
use App\Models\Album;
use App\Models\Photo;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\Precomputing\Base\BasePrecomputingTest;

/**
 * Test RecomputePhotoBucketsJob.
 */
class RecomputePhotoBucketsJobTest extends BasePrecomputingTest
{
	private function setInstanceDefaults(string $sorting_col = 'created_at', string $granularity = 'year'): void
	{
		DB::table('configs')->where('key', '=', 'sorting_photos_col')->update(['value' => $sorting_col]);
		DB::table('configs')->where('key', '=', 'timeline_photos_granularity')->update(['value' => $granularity]);
	}

	public function testPhotoMetadataChangeRecomputesLinkedAlbum(): void
	{
		$this->setInstanceDefaults(sorting_col: 'created_at', granularity: 'year');
		$user = User::factory()->create();
		$album = Album::factory()->as_root()->owned_by($user)->create();
		$album->photo_timeline = TimelinePhotoGranularity::MONTH;
		$album->save();

		$photo = Photo::factory()->owned_by($user)->in($album)->create(['created_at' => '2026-07-01 14:05:00']);

		$row = DB::table('photo_album')->where('photo_id', '=', $photo->id)->first();
		$this->assertNull($row->bucket_key);

		new RecomputePhotoBucketsJob($photo->id)->handle();

		// Granularity-free: the album's month granularity does not shape it.
		$row = DB::table('photo_album')->where('photo_id', '=', $photo->id)->first();
		$this->assertSame('2026-07-01-14', $row->bucket_key);
	}

	public function testUnknownPhotoOrZeroLinksIsNoOp(): void
	{
		Event::fake([PhotoBucketsRecomputed::class]);

		// Must not throw.
		new RecomputePhotoBucketsJob('nonexistent-photo-id-0000000')->handle();
		$this->assertTrue(true);

		// No rows were touched, so there is nothing to invalidate.
		Event::assertNotDispatched(PhotoBucketsRecomputed::class);
	}

	/**
	 * The job bulk-`upsert()`s every linked album's `photo_album.bucket_key`,
	 * bypassing Eloquent events entirely - it must dispatch the dedicated
	 * photo-listing cache-invalidation signal itself once that write has
	 * landed, since nothing else will (regression coverage for the bucket
	 * recompute + cache invalidation gap, e.g. after a rating change).
	 */
	public function testDispatchesPhotoBucketsRecomputedAfterUpsert(): void
	{
		$this->setInstanceDefaults(sorting_col: 'created_at', granularity: 'year');
		$user = User::factory()->create();
		$album1 = Album::factory()->as_root()->owned_by($user)->create();
		$album2 = Album::factory()->as_root()->owned_by($user)->create();

		$photo = Photo::factory()->owned_by($user)->create();
		DB::table('photo_album')->insert(['photo_id' => $photo->id, 'album_id' => $album1->id]);
		DB::table('photo_album')->insert(['photo_id' => $photo->id, 'album_id' => $album2->id]);

		Event::fake([PhotoBucketsRecomputed::class]);

		new RecomputePhotoBucketsJob($photo->id)->handle();

		Event::assertDispatched(
			PhotoBucketsRecomputed::class,
			fn (PhotoBucketsRecomputed $event): bool => empty(array_diff([$album1->id, $album2->id], $event->album_ids)) &&
				empty(array_diff($event->album_ids, [$album1->id, $album2->id]))
		);
	}

	public function testRecomputesInOneBulkUpdateNotOnePerAlbum(): void
	{
		$this->setInstanceDefaults(sorting_col: 'created_at', granularity: 'year');
		$user = User::factory()->create();
		$album1 = Album::factory()->as_root()->owned_by($user)->create();
		$album2 = Album::factory()->as_root()->owned_by($user)->create();

		$photo = Photo::factory()->owned_by($user)->create();
		DB::table('photo_album')->insert(['photo_id' => $photo->id, 'album_id' => $album1->id]);
		DB::table('photo_album')->insert(['photo_id' => $photo->id, 'album_id' => $album2->id]);

		DB::flushQueryLog();
		DB::enableQueryLog();
		new RecomputePhotoBucketsJob($photo->id)->handle();
		$log = DB::getQueryLog();
		DB::flushQueryLog();
		DB::disableQueryLog();

		$write_queries = array_filter($log, fn (array $q): bool => preg_match('/^(update|insert)/i', trim($q['query'])) === 1);
		$this->assertCount(1, $write_queries, 'Expected exactly one bulk write query, got: ' . implode(' | ', array_column($write_queries, 'query')));
	}

	/**
	 * Recomputing one photo linked into two albums with different sort
	 * columns yields one key per `photo_album` row.
	 */
	public function testSamePhotoInTwoAlbumsWithDifferentSortColumnsDiverges(): void
	{
		$this->setInstanceDefaults(sorting_col: 'created_at', granularity: 'year');
		$user = User::factory()->create();
		$album_a = Album::factory()->as_root()->owned_by($user)->create();
		$album_b = Album::factory()->as_root()->owned_by($user)->create();
		$album_b->photo_sorting = new \App\DTO\PhotoSortingCriterion(\App\Enum\ColumnSortingType::IS_HIGHLIGHTED, \App\Enum\OrderSortingType::DESC);
		$album_b->save();

		$photo = Photo::factory()->owned_by($user)->create(['created_at' => '2026-07-01 14:05:00', 'is_highlighted' => true]);
		DB::table('photo_album')->insert(['photo_id' => $photo->id, 'album_id' => $album_a->id]);
		// Feature 129, FR-129-06: the key reads the highlight of the album row.
		DB::table('photo_album')->insert(['photo_id' => $photo->id, 'album_id' => $album_b->id, 'is_highlighted' => true]);

		new RecomputePhotoBucketsJob($photo->id)->handle();

		$row_a = DB::table('photo_album')->where('photo_id', '=', $photo->id)->where('album_id', '=', $album_a->id)->first();
		$row_b = DB::table('photo_album')->where('photo_id', '=', $photo->id)->where('album_id', '=', $album_b->id)->first();

		$this->assertSame('2026-07-01-14', $row_a->bucket_key);
		$this->assertSame('1', $row_b->bucket_key);
	}

	/**
	 * FR-092-01/ADR-092-02: a photo sorted by `taken_at` is keyed in the
	 * zone it was taken in (S-092-04).
	 */
	public function testTakenAtKeyIsCaptureLocal(): void
	{
		$this->setInstanceDefaults(sorting_col: 'taken_at', granularity: 'hour');
		$user = User::factory()->create();
		$album = Album::factory()->as_root()->owned_by($user)->create();
		$photo = Photo::factory()->owned_by($user)->in($album)->create();
		DB::table('photos')->where('id', '=', $photo->id)->update(['taken_key' => '2026-07-01-16']);

		new RecomputePhotoBucketsJob($photo->id)->handle();

		$this->assertSame('2026-07-01-16', DB::table('photo_album')->where('photo_id', '=', $photo->id)->value('bucket_key'));
	}

	public function testAlbumWithOwnPerAlbumSortOverrideIsUsedOverInstanceDefault(): void
	{
		$this->setInstanceDefaults(sorting_col: 'created_at', granularity: 'year');
		$user = User::factory()->create();
		$album = Album::factory()->as_root()->owned_by($user)->create();
		$album->photo_sorting = new \App\DTO\PhotoSortingCriterion(\App\Enum\ColumnSortingType::OWNER_ID, \App\Enum\OrderSortingType::ASC);
		$album->save();

		$photo = Photo::factory()->owned_by($user)->create();
		DB::table('photo_album')->insert(['photo_id' => $photo->id, 'album_id' => $album->id]);

		new RecomputePhotoBucketsJob($photo->id)->handle();

		$row = DB::table('photo_album')->where('photo_id', '=', $photo->id)->where('album_id', '=', $album->id)->first();
		$this->assertNull($row->bucket_key);
	}
}
