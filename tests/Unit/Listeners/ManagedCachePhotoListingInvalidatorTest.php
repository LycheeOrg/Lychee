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

namespace Tests\Unit\Listeners;

use App\Actions\Album\CreatePersonAlbum;
use App\Enum\ColumnSortingPhotoType;
use App\Enum\SmartAlbumType;
use App\Enum\TimelinePhotoGranularity;
use App\Events\AlbumPhotoSortingChanged;
use App\Events\PhotoBucketsRecomputed;
use App\Events\PhotoDeleted;
use App\Events\PhotoHighlightToggled;
use App\Events\PhotoLocationDecoded;
use App\Events\PhotoMoved;
use App\Events\PhotoPositionChanged;
use App\Events\PhotoRatingChanged;
use App\Events\PhotoSaved;
use App\Events\PhotoTagsChanged;
use App\Events\PhotoVersionChanged;
use App\Listeners\ManagedCachePhotoListingInvalidator;
use App\Listeners\ManagedCacheSearchListingInvalidator;
use App\Models\Album;
use App\Models\Face;
use App\Models\Person;
use App\Models\Photo;
use App\Models\Tag;
use App\Models\TagAlbum;
use App\Models\User;
use App\Repositories\ConfigManager;
use App\Services\Cache\CacheKeyProvider;
use App\Services\Cache\ManagedCacheService;
use App\Services\PhotoBucketComputer;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\AbstractTestCase;

/**
 * Covers {@see \App\Listeners\ManagedCachePhotoListingInvalidator}. Direct
 * structural precedent:
 * {@see \Tests\Unit\Listeners\ManagedCacheAlbumListingInvalidatorTest}.
 */
class ManagedCachePhotoListingInvalidatorTest extends AbstractTestCase
{
	use DatabaseTransactions;

	private ManagedCacheService $cache_service;
	private CacheKeyProvider $cache_key_provider;
	private ManagedCachePhotoListingInvalidator $listener;

	protected function setUp(): void
	{
		parent::setUp();
		config(['features.enable-caching' => true]);

		// Timeline's effective sort/granularity (F-066-10) - CREATED_AT/YEAR
		// by default, mirroring TimelineAlbumTest's own fixture convention.
		$this->listener = $this->makeListener(ColumnSortingPhotoType::CREATED_AT, TimelinePhotoGranularity::YEAR);
	}

	private function makeListener(ColumnSortingPhotoType $order, TimelinePhotoGranularity $granularity): ManagedCachePhotoListingInvalidator
	{
		$config_manager = \Mockery::mock(ConfigManager::class);
		$config_manager->shouldReceive('getValueAsBool')->with('managed_cache_enabled')->andReturn(true);
		$config_manager->shouldReceive('getValueAsEnum')->with('timeline_photos_order', ColumnSortingPhotoType::class)->andReturn($order);
		$config_manager->shouldReceive('getValueAsEnum')->with('timeline_photos_granularity', TimelinePhotoGranularity::class)->andReturn($granularity);
		$config_manager->shouldReceive('getValueAsString')->andReturn('Y');

		$this->cache_service = new ManagedCacheService($config_manager);
		$this->cache_key_provider = new CacheKeyProvider();

		return new ManagedCachePhotoListingInvalidator($this->cache_service, $this->cache_key_provider, $config_manager, new PhotoBucketComputer($config_manager));
	}

	protected function tearDown(): void
	{
		\Mockery::close();
		parent::tearDown();
	}

	/** @param string[] $tags */
	private function seedCache(string $key, array $tags): void
	{
		$this->cache_service->remember($key, $tags, fn (): string => 'value', ttl: 60);
	}

	private function assertEvicted(string $key): void
	{
		self::assertNull(Cache::get($key), "expected key [{$key}] to have been evicted");
	}

	private function assertNotEvicted(string $key): void
	{
		self::assertNotNull(Cache::get($key), "expected key [{$key}] to still be cached");
	}

	// ── PhotoSaved ──────────────────────────────────────────────

	public function testPhotoSavedEvictsEveryAlbumThatPhotoIsLinkedInto(): void
	{
		$user = User::factory()->create();
		$album_a = Album::factory()->as_root()->owned_by($user)->create();
		$album_b = Album::factory()->as_root()->owned_by($user)->create();
		$unrelated = Album::factory()->as_root()->owned_by($user)->create();
		$photo = Photo::factory()->owned_by($user)->in($album_a)->create();
		$photo->albums()->attach($album_b->id);

		$this->seedCache('k:a', [$this->cache_key_provider->photoListingTag($album_a->id)]);
		$this->seedCache('k:b', [$this->cache_key_provider->photoListingTag($album_b->id)]);
		$this->seedCache('k:unrelated', [$this->cache_key_provider->photoListingTag($unrelated->id)]);

		$this->listener->handlePhotoSaved(new PhotoSaved([$photo->id]));

		$this->assertEvicted('k:a');
		$this->assertEvicted('k:b');
		$this->assertNotEvicted('k:unrelated');
	}

	public function testPhotoSavedWithEmptyIdsIsNoOp(): void
	{
		$this->seedCache('k:x', ['some-tag']);
		$this->listener->handlePhotoSaved(new PhotoSaved([]));
		$this->assertNotEvicted('k:x');
	}

	// ── PhotoLocationDecoded (Feature 131, FR-131-05, Q-131-10) ──

	public function testPhotoLocationDecodedEvictsItsAlbumsAndTimelineBucket(): void
	{
		$user = User::factory()->create();
		$album = Album::factory()->as_root()->owned_by($user)->create();
		$unrelated = Album::factory()->as_root()->owned_by($user)->create();
		$photo = Photo::factory()->owned_by($user)->in($album)->create(['created_at' => new Carbon('2024-05-01')]);

		$this->seedCache('k:album', [$this->cache_key_provider->photoListingTag($album->id)]);
		$this->seedCache('k:unrelated', [$this->cache_key_provider->photoListingTag($unrelated->id)]);
		$this->seedCache('k:timeline-2024', [$this->cache_key_provider->photoListingBucketTag('timeline', '2024')]);
		$this->seedCache('k:timeline-2022', [$this->cache_key_provider->photoListingBucketTag('timeline', '2022')]);

		$this->listener->handlePhotoLocationDecoded(new PhotoLocationDecoded([$photo->id]));

		$this->assertEvicted('k:album');
		$this->assertNotEvicted('k:unrelated');
		$this->assertEvicted('k:timeline-2024');
		$this->assertNotEvicted('k:timeline-2022');
	}

	/**
	 * Q-131-13 A: v8 requests Timeline details by photo id; those entries
	 * carry only the coarse Timeline tag, so a decoded name must evict it.
	 */
	public function testPhotoLocationDecodedEvictsTimelineCoarseTag(): void
	{
		$user = User::factory()->create();
		$photo = Photo::factory()->owned_by($user)->create(['created_at' => new Carbon('2024-05-01')]);
		// A regular album the photo is not in: smart albums are evicted too (Q-131-14 A).
		$unrelated = Album::factory()->as_root()->owned_by($user)->create();

		$this->seedCache('k:timeline-coarse', [$this->cache_key_provider->photoListingTag('timeline')]);
		$this->seedCache('k:unrelated', [$this->cache_key_provider->photoListingTag($unrelated->id)]);

		$this->listener->handlePhotoLocationDecoded(new PhotoLocationDecoded([$photo->id]));

		$this->assertEvicted('k:timeline-coarse');
		$this->assertNotEvicted('k:unrelated');
	}

	public function testPhotoLocationDecodedWithEmptyIdsIsNoOp(): void
	{
		$this->seedCache('k:x', ['some-tag']);
		$this->seedCache('k:timeline-coarse', [$this->cache_key_provider->photoListingTag('timeline')]);
		$this->listener->handlePhotoLocationDecoded(new PhotoLocationDecoded([]));
		$this->assertNotEvicted('k:x');
		$this->assertNotEvicted('k:timeline-coarse');
	}

	/**
	 * Q-131-10 A: the decoded place name reaches the caches that hold it,
	 * and nothing else (no album stats/size recompute, no thumb refresh).
	 */
	public function testPhotoLocationDecodedOnlyReachesPhotoListingAndSearchCaches(): void
	{
		/** @var \Illuminate\Events\Dispatcher $dispatcher */
		$dispatcher = Event::getFacadeRoot();

		self::assertEqualsCanonicalizing(
			[
				ManagedCachePhotoListingInvalidator::class . '@handlePhotoLocationDecoded',
				ManagedCacheSearchListingInvalidator::class . '@handle',
			],
			$dispatcher->getRawListeners()[PhotoLocationDecoded::class] ?? [],
		);
	}

	// ── Beyond the photo's regular albums (Feature 131, Q-131-14 A, S-131-17) ──

	/**
	 * A GPS edit: `PhotoSaved` reaches the photo's regular albums only, this
	 * event the listings that select the photo by condition.
	 */
	public function testPhotoPositionChangedEvictsSmartTagAndPersonAlbumsOfThePhoto(): void
	{
		$photo = $this->photoInTagAndPersonAlbum();

		$this->listener->handlePhotoPositionChanged(new PhotoPositionChanged([$photo->id]));

		$this->assertSmartTagAndPersonAlbumsEvicted();
	}

	public function testPhotoLocationDecodedEvictsSmartTagAndPersonAlbumsOfThePhoto(): void
	{
		$photo = $this->photoInTagAndPersonAlbum();

		$this->listener->handlePhotoLocationDecoded(new PhotoLocationDecoded([$photo->id]));

		$this->assertSmartTagAndPersonAlbumsEvicted();
	}

	public function testPhotoPositionChangedWithEmptyIdsIsNoOp(): void
	{
		$this->seedCache('k:highlighted', [$this->cache_key_provider->photoListingTag(SmartAlbumType::HIGHLIGHTED->value)]);

		$this->listener->handlePhotoPositionChanged(new PhotoPositionChanged([]));

		$this->assertNotEvicted('k:highlighted');
	}

	public function testPhotoPositionChangedOnlyReachesPhotoListingCaches(): void
	{
		/** @var \Illuminate\Events\Dispatcher $dispatcher */
		$dispatcher = Event::getFacadeRoot();

		self::assertSame(
			[ManagedCachePhotoListingInvalidator::class . '@handlePhotoPositionChanged'],
			$dispatcher->getRawListeners()[PhotoPositionChanged::class] ?? [],
		);
	}

	// ── PhotoVersionChanged (Feature 134, FR-134-13, S-134-71) ──

	/**
	 * Another version became current: `PhotoSaved` reaches the photo's regular
	 * albums only, this event the smart and tag albums. The switch deleted the
	 * faces of the replaced image, so their person albums are named by
	 * `PhotoPersonsChanged`, not found here.
	 */
	public function testPhotoVersionChangedEvictsSmartAndTagAlbumsOfThePhoto(): void
	{
		$photo = $this->photoInTagAndPersonAlbum();
		Face::query()->where('photo_id', '=', $photo->id)->delete();

		$this->listener->handlePhotoVersionChanged(new PhotoVersionChanged([$photo->id]));

		foreach (SmartAlbumType::cases() as $smart_album) {
			$this->assertEvicted('k:smart-' . $smart_album->value);
		}
		$this->assertEvicted('k:tag-album');
		$this->assertNotEvicted('k:person-album');
		$this->assertNotEvicted('k:other-tag-album');
		$this->assertNotEvicted('k:unrelated');
	}

	public function testPhotoVersionChangedWithEmptyIdsIsNoOp(): void
	{
		$this->seedCache('k:highlighted', [$this->cache_key_provider->photoListingTag(SmartAlbumType::HIGHLIGHTED->value)]);

		$this->listener->handlePhotoVersionChanged(new PhotoVersionChanged([]));

		$this->assertNotEvicted('k:highlighted');
	}

	public function testPhotoVersionChangedOnlyReachesPhotoListingCaches(): void
	{
		/** @var \Illuminate\Events\Dispatcher $dispatcher */
		$dispatcher = Event::getFacadeRoot();

		self::assertSame(
			[ManagedCachePhotoListingInvalidator::class . '@handlePhotoVersionChanged'],
			$dispatcher->getRawListeners()[PhotoVersionChanged::class] ?? [],
		);
	}

	/**
	 * A photo in one tag album (by its tag) and one person album (by the
	 * person of its face), with a cached listing for each, for every smart
	 * album, and for a tag album and a regular album it is not in.
	 */
	private function photoInTagAndPersonAlbum(): Photo
	{
		$user = User::factory()->create();
		$this->actingAs($user);
		$tag = Tag::factory()->create();
		$other_tag = Tag::factory()->create();
		$photo = Photo::factory()->owned_by($user)->create();
		$photo->tags()->sync([$tag->id]);
		$person = Person::factory()->create();
		Face::factory()->for_photo($photo)->for_person($person)->create();

		$tag_album = TagAlbum::factory()->owned_by($user)->of_tags([$tag])->create();
		$other_tag_album = TagAlbum::factory()->owned_by($user)->of_tags([$other_tag])->create();
		$person_album = resolve(CreatePersonAlbum::class)->create('People', [$person->id], false);
		$unrelated = Album::factory()->as_root()->owned_by($user)->create();

		foreach (SmartAlbumType::cases() as $smart_album) {
			$this->seedCache('k:smart-' . $smart_album->value, [$this->cache_key_provider->photoListingTag($smart_album->value)]);
		}
		$this->seedCache('k:tag-album', [$this->cache_key_provider->photoListingTag($tag_album->id)]);
		$this->seedCache('k:person-album', [$this->cache_key_provider->photoListingTag($person_album->id)]);
		$this->seedCache('k:other-tag-album', [$this->cache_key_provider->photoListingTag($other_tag_album->id)]);
		$this->seedCache('k:unrelated', [$this->cache_key_provider->photoListingTag($unrelated->id)]);

		return $photo;
	}

	private function assertSmartTagAndPersonAlbumsEvicted(): void
	{
		foreach (SmartAlbumType::cases() as $smart_album) {
			$this->assertEvicted('k:smart-' . $smart_album->value);
		}
		$this->assertEvicted('k:tag-album');
		$this->assertEvicted('k:person-album');
		$this->assertNotEvicted('k:other-tag-album');
		$this->assertNotEvicted('k:unrelated');
	}

	// ── Timeline fine/coarse tag scoping (F-066-10, S-066-10/S-066-11) ──

	public function testPhotoSavedEvictsOnlyTheTouchedTimelineBucketPlusBucketsTierTag(): void
	{
		$user = User::factory()->create();
		$photo = Photo::factory()->owned_by($user)->create(['created_at' => new Carbon('2024-05-01')]);

		$this->seedCache('k:timeline-2024', [$this->cache_key_provider->photoListingBucketTag('timeline', '2024')]);
		$this->seedCache('k:timeline-2022', [$this->cache_key_provider->photoListingBucketTag('timeline', '2022')]);
		$this->seedCache('k:timeline-buckets-tier', [$this->cache_key_provider->photoBucketsTierTag('timeline')]);
		// Simulates an unrelated cached `ratios`/`details` window, which
		// carries only the coarse tag (no fine bucket tag) e.g. a
		// `photo_ids[]`-scoped request - must survive (this is the bug the
		// dedicated buckets-tier tag fixes: the coarse tag must not be used
		// to reach the buckets tier, since it would also evict this).
		$this->seedCache('k:timeline-coarse', [$this->cache_key_provider->photoListingTag('timeline')]);

		$this->listener->handlePhotoSaved(new PhotoSaved([$photo->id]));

		$this->assertEvicted('k:timeline-2024');
		$this->assertNotEvicted('k:timeline-2022');
		$this->assertEvicted('k:timeline-buckets-tier');
		$this->assertNotEvicted('k:timeline-coarse');
	}

	public function testPhotoSavedWithPreviousDatesEvictsBothPreviousAndCurrentTimelineBucket(): void
	{
		$user = User::factory()->create();
		$photo = Photo::factory()->owned_by($user)->create(['created_at' => new Carbon('2024-05-01')]);

		$this->seedCache('k:timeline-2024', [$this->cache_key_provider->photoListingBucketTag('timeline', '2024')]);
		$this->seedCache('k:timeline-2022', [$this->cache_key_provider->photoListingBucketTag('timeline', '2022')]);
		$this->seedCache('k:timeline-buckets-tier', [$this->cache_key_provider->photoBucketsTierTag('timeline')]);
		$this->seedCache('k:timeline-coarse', [$this->cache_key_provider->photoListingTag('timeline')]);

		// The photo's sort date moved from 2022 to (the now-saved) 2024 -
		// both buckets' fine tags must go, not just the new one.
		$this->listener->handlePhotoSaved(new PhotoSaved([$photo->id], [$photo->id => ['created_at' => '2022-01-01 00:00:00']]));

		$this->assertEvicted('k:timeline-2024');
		$this->assertEvicted('k:timeline-2022');
		$this->assertEvicted('k:timeline-buckets-tier');
		$this->assertNotEvicted('k:timeline-coarse');
	}

	public function testPhotoSavedWithUnresolvablePreviousBucketFallsBackToCoarseTag(): void
	{
		$user = User::factory()->create();
		$photo = Photo::factory()->owned_by($user)->create(['created_at' => new Carbon('2024-05-01')]);

		$this->seedCache('k:timeline-2024', [$this->cache_key_provider->photoListingBucketTag('timeline', '2024')]);
		$this->seedCache('k:timeline-2022', [$this->cache_key_provider->photoListingBucketTag('timeline', '2022')]);
		$this->seedCache('k:timeline-coarse', [$this->cache_key_provider->photoListingTag('timeline')]);

		// A previous-dates entry exists for this photo (so the caller does
		// know a bucket-relevant column may have changed), but it doesn't
		// cover the currently-configured sort column ('created_at') - the
		// previous bucket genuinely can't be resolved, so the fallback is
		// the coarse tag, not a guess at which specific bucket it was.
		$this->listener->handlePhotoSaved(new PhotoSaved([$photo->id], [$photo->id => ['taken_key' => '2022-01-01-00']]));

		$this->assertEvicted('k:timeline-2024');
		$this->assertNotEvicted('k:timeline-2022');
		$this->assertEvicted('k:timeline-coarse');
	}

	/**
	 * FR-092-17, S-092-18: with the Timeline sorted by `taken_at`, the old
	 * and new buckets resolve from `taken_key` (capture-local), others stay.
	 */
	public function testTakenAtTimelineBucketsResolveFromTakenKey(): void
	{
		$this->listener = $this->makeListener(ColumnSortingPhotoType::TAKEN_AT, TimelinePhotoGranularity::HOUR);
		$user = User::factory()->create();
		$photo = Photo::factory()->owned_by($user)->create();
		DB::table('photos')->where('id', '=', $photo->id)->update(['taken_key' => '2026-07-01-16']);

		$this->seedCache('k:new', [$this->cache_key_provider->photoListingBucketTag('timeline', '2026-07-01-16')]);
		$this->seedCache('k:old', [$this->cache_key_provider->photoListingBucketTag('timeline', '2025-01-01-08')]);
		$this->seedCache('k:other', [$this->cache_key_provider->photoListingBucketTag('timeline', '2026-07-01-14')]);

		$this->listener->handlePhotoSaved(new PhotoSaved([$photo->id], [$photo->id => ['created_at' => null, 'taken_key' => '2025-01-01-08']]));

		$this->assertEvicted('k:new');
		$this->assertEvicted('k:old');
		$this->assertNotEvicted('k:other');
	}

	public function testPhotoMovedEvictsOnlyTheTouchedTimelineBucketPlusBucketsTierTag(): void
	{
		$user = User::factory()->create();
		$from = Album::factory()->as_root()->owned_by($user)->create();
		$to = Album::factory()->as_root()->owned_by($user)->create();
		$photo = Photo::factory()->owned_by($user)->in($from)->create(['created_at' => new Carbon('2024-05-01')]);

		$this->seedCache('k:timeline-2024', [$this->cache_key_provider->photoListingBucketTag('timeline', '2024')]);
		$this->seedCache('k:timeline-2022', [$this->cache_key_provider->photoListingBucketTag('timeline', '2022')]);
		$this->seedCache('k:timeline-buckets-tier', [$this->cache_key_provider->photoBucketsTierTag('timeline')]);
		$this->seedCache('k:timeline-coarse', [$this->cache_key_provider->photoListingTag('timeline')]);

		$this->listener->handlePhotoMoved(new PhotoMoved([$photo->id], $from->id, $to->id));

		$this->assertEvicted('k:timeline-2024');
		$this->assertNotEvicted('k:timeline-2022');
		$this->assertEvicted('k:timeline-buckets-tier');
		$this->assertNotEvicted('k:timeline-coarse');
	}

	public function testPhotoDeletedEvictsTimelineCoarseTagOnlyNoFineBucketTag(): void
	{
		$user = User::factory()->create();
		$album = Album::factory()->as_root()->owned_by($user)->create();

		$this->seedCache('k:timeline-2024', [$this->cache_key_provider->photoListingBucketTag('timeline', '2024')]);
		$this->seedCache('k:timeline-coarse', [$this->cache_key_provider->photoListingTag('timeline')]);

		$this->listener->handlePhotoDeleted(new PhotoDeleted($album->id));

		// Documented tradeoff (S-066-11): no photo_ids available post-delete
		// to resolve a fine bucket, so only the coarse tag is evicted.
		$this->assertNotEvicted('k:timeline-2024');
		$this->assertEvicted('k:timeline-coarse');
	}

	// ── PhotoMoved ──────────────────────────────────────────────

	public function testPhotoMovedEvictsBothSourceAndDestinationAlbums(): void
	{
		$user = User::factory()->create();
		$from = Album::factory()->as_root()->owned_by($user)->create();
		$to = Album::factory()->as_root()->owned_by($user)->create();
		$unrelated = Album::factory()->as_root()->owned_by($user)->create();

		$this->seedCache('k:from', [$this->cache_key_provider->photoListingTag($from->id)]);
		$this->seedCache('k:to', [$this->cache_key_provider->photoListingTag($to->id)]);
		$this->seedCache('k:unrelated', [$this->cache_key_provider->photoListingTag($unrelated->id)]);

		$this->listener->handlePhotoMoved(new PhotoMoved(['photo-1'], $from->id, $to->id));

		$this->assertEvicted('k:from');
		$this->assertEvicted('k:to');
		$this->assertNotEvicted('k:unrelated');
	}

	// ── PhotoDeleted ──────────────────────────────────────────────

	public function testPhotoDeletedEvictsThatAlbumOnly(): void
	{
		$user = User::factory()->create();
		$album = Album::factory()->as_root()->owned_by($user)->create();
		$unrelated = Album::factory()->as_root()->owned_by($user)->create();

		$this->seedCache('k:album', [$this->cache_key_provider->photoListingTag($album->id)]);
		$this->seedCache('k:unrelated', [$this->cache_key_provider->photoListingTag($unrelated->id)]);

		$this->listener->handlePhotoDeleted(new PhotoDeleted($album->id));

		$this->assertEvicted('k:album');
		$this->assertNotEvicted('k:unrelated');
	}

	// ── AlbumPhotoSortingChanged dedicated signal ─────────────────

	public function testAlbumPhotoSortingChangedEvictsListedAlbumsOnly(): void
	{
		$user = User::factory()->create();
		$album = Album::factory()->as_root()->owned_by($user)->create();
		$unrelated = Album::factory()->as_root()->owned_by($user)->create();

		$this->seedCache('k:album', [$this->cache_key_provider->photoListingTag($album->id)]);
		$this->seedCache('k:unrelated', [$this->cache_key_provider->photoListingTag($unrelated->id)]);

		$this->listener->handleAlbumPhotoSortingChanged(new AlbumPhotoSortingChanged([$album->id]));

		$this->assertEvicted('k:album');
		$this->assertNotEvicted('k:unrelated');
	}

	// ── PhotoBucketsRecomputed dedicated signal ───────────────────

	public function testPhotoBucketsRecomputedEvictsListedAlbumsOnly(): void
	{
		$user = User::factory()->create();
		$album_a = Album::factory()->as_root()->owned_by($user)->create();
		$album_b = Album::factory()->as_root()->owned_by($user)->create();
		$unrelated = Album::factory()->as_root()->owned_by($user)->create();

		$this->seedCache('k:a', [$this->cache_key_provider->photoListingTag($album_a->id)]);
		$this->seedCache('k:b', [$this->cache_key_provider->photoListingTag($album_b->id)]);
		$this->seedCache('k:unrelated', [$this->cache_key_provider->photoListingTag($unrelated->id)]);

		$this->listener->handlePhotoBucketsRecomputed(new PhotoBucketsRecomputed([$album_a->id, $album_b->id]));

		$this->assertEvicted('k:a');
		$this->assertEvicted('k:b');
		$this->assertNotEvicted('k:unrelated');
	}

	public function testPhotoBucketsRecomputedWithEmptyIdsIsNoOp(): void
	{
		$this->seedCache('k:x', ['some-tag']);
		$this->listener->handlePhotoBucketsRecomputed(new PhotoBucketsRecomputed([]));
		$this->assertNotEvicted('k:x');
	}

	// ── PhotoTagsChanged ────────────────────────────────────────────

	public function testPhotoTagsChangedEvictsOnlyTagAlbumsWhoseTagSetOverlaps(): void
	{
		$user = User::factory()->create();
		$tag_a = Tag::factory()->create();
		$tag_b = Tag::factory()->create();
		$tag_album_a = TagAlbum::factory()->owned_by($user)->of_tags([$tag_a])->create();
		$tag_album_b = TagAlbum::factory()->owned_by($user)->of_tags([$tag_b])->create();

		$this->seedCache('k:a', [$this->cache_key_provider->photoListingTag($tag_album_a->id)]);
		$this->seedCache('k:b', [$this->cache_key_provider->photoListingTag($tag_album_b->id)]);

		$this->listener->handlePhotoTagsChanged(new PhotoTagsChanged(['photo-1'], [$tag_a->id]));

		$this->assertEvicted('k:a');
		$this->assertNotEvicted('k:b');
	}

	public function testPhotoTagsChangedWithEmptyTagIdsIsNoOp(): void
	{
		$this->seedCache('k:x', ['some-tag']);
		$this->listener->handlePhotoTagsChanged(new PhotoTagsChanged(['photo-1'], []));
		$this->assertNotEvicted('k:x');
	}

	// ── PhotoRatingChanged ──────────────────────────────────────────

	public function testPhotoRatingChangedEvictsEveryRatingDependentSmartAlbum(): void
	{
		$this->seedCache('k:five-stars', [$this->cache_key_provider->photoListingTag('five_stars')]);
		$this->seedCache('k:unrated', [$this->cache_key_provider->photoListingTag('unrated')]);
		$this->seedCache('k:unrelated', [$this->cache_key_provider->photoListingTag('highlighted')]);

		$this->listener->handlePhotoRatingChanged(new PhotoRatingChanged('photo-1'));

		$this->assertEvicted('k:five-stars');
		$this->assertEvicted('k:unrated');
		$this->assertNotEvicted('k:unrelated');
	}

	// ── PhotoHighlightToggled ───────────────────────────────────────

	public function testPhotoHighlightToggledEvictsOnlyTheHighlightedSmartAlbum(): void
	{
		$this->seedCache('k:highlighted', [$this->cache_key_provider->photoListingTag('highlighted')]);
		$this->seedCache('k:unrelated', [$this->cache_key_provider->photoListingTag('five_stars')]);

		$this->listener->handlePhotoHighlightToggled(new PhotoHighlightToggled(['photo-1']));

		$this->assertEvicted('k:highlighted');
		$this->assertNotEvicted('k:unrelated');
	}
}
