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

namespace Tests\Feature_v3\Album;

use App\Enum\SmartAlbumType;
use App\Models\AccessPermission;
use App\Models\Album;
use App\Models\AlbumUserThumb;
use App\Models\Configs;
use App\Models\Face;
use App\Models\Person;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Feature_v3\Base\BaseApiWithDataTest;

/**
 * Covers Feature 062 FR-062-09..11/15, S-062-14..18/22..27.
 */
class AlbumCategoryV3Test extends BaseApiWithDataTest
{
	// ── Flag gate (S-062-18) ──────────────────────────────────────────

	public function testFlagOffReturns403ForEveryCategoryRoute(): void
	{
		config(['features.v8' => false]);

		$this->assertForbidden($this->actingAs($this->admin)->getJsonV3('Albums/smart'));
		$this->assertForbidden($this->actingAs($this->admin)->getJsonV3('Albums/tags'));
		$this->assertForbidden($this->actingAs($this->admin)->getJsonV3('Albums/tags/rights'));
		$this->assertForbidden($this->actingAs($this->admin)->getJsonV3('Albums/persons?scope=own'));
		$this->assertForbidden($this->actingAs($this->admin)->getJsonV3('Albums/pinned?scope=own'));
	}

	// ── smart (S-062-14) ───────────────────────────────────────────────

	public function testSmartReturnsSameSetAsV2(): void
	{
		$json = $this->actingAs($this->userMayUpload1)->getJsonV3('Albums/smart')->assertOk()->json();

		self::assertSame(['ids', 'titles', 'cover_ids', 'owner_ids'], array_keys($json));
		self::assertNotEmpty($json['ids']);
	}

	/**
	 * S-062-14 (FR-062-16): every visible smart album's cover is cached for the
	 * viewer → one batched `album_user_thumbs` lookup, and the only `photos`
	 * queries are the primary-key validity checks of the date-dependent
	 * `on_this_day` and `recent`.
	 */
	public function testSmartWithEveryCoverCachedRunsOnlyDateDependentValidityQueries(): void
	{
		$this->travelTo(new \DateTimeImmutable('2026-10-03 12:00:00'));
		DB::table('photos')->where('id', '=', $this->photoUnsorted->id)->update(['taken_at' => '2020-10-03 12:00:00', 'taken_key' => '2020-10-03-12', 'month_day_key' => 1003, 'created_at' => '2026-10-03 11:00:00']);

		$ids = $this->actingAs($this->userMayUpload1)->getJsonV3('Albums/smart')->assertOk()->json('ids');
		self::assertContains(SmartAlbumType::ON_THIS_DAY->value, $ids);
		self::assertContains(SmartAlbumType::RECENT->value, $ids);
		foreach ($ids as $id) {
			AlbumUserThumb::query()->updateOrCreate(
				['user_id' => $this->userMayUpload1->id, 'album_id' => $id],
				['photo_id' => $this->photoUnsorted->id],
			);
		}

		DB::flushQueryLog();
		DB::enableQueryLog();
		$json = $this->actingAs($this->userMayUpload1)->getJsonV3('Albums/smart')->assertOk()->json();
		$log = DB::getQueryLog();
		DB::flushQueryLog();
		DB::disableQueryLog();

		// AlbumFactory::getAllBuiltInSmartAlbums(false) still runs one cheap
		// AccessPermission lookup per smart album type; only photos queries count.
		$photo_queries = array_filter($log, fn (array $q): bool => preg_match('/\bphotos\b/i', $q['query']) === 1);
		self::assertCount(2, $photo_queries, 'Cached covers must not trigger a photos query beyond the on_this_day and recent validity checks.');
		self::assertSame(array_fill(0, count($ids), $this->photoUnsorted->id), $json['cover_ids']);
	}

	/**
	 * S-062-34 (FR-062-16): no cached row for the viewer → the cover is
	 * resolved live and the viewer's row is seeded for the next request.
	 */
	public function testSmartCacheMissResolvesLiveAndSeedsCache(): void
	{
		AlbumUserThumb::query()
			->where('user_id', '=', $this->userMayUpload1->id)
			->where('album_id', '=', SmartAlbumType::UNSORTED->value)
			->delete();

		$json = $this->actingAs($this->userMayUpload1)->getJsonV3('Albums/smart')->assertOk()->json();

		$unsorted_index = array_search(SmartAlbumType::UNSORTED->value, $json['ids'], true);
		self::assertNotFalse($unsorted_index, 'unsorted must be visible to a may-upload user.');
		$cover_id = $json['cover_ids'][$unsorted_index];
		self::assertNotNull($cover_id, 'A smart album holding a qualifying photo must get a cover on a cache miss.');
		self::assertSame(
			$cover_id,
			AlbumUserThumb::query()
				->where('user_id', '=', $this->userMayUpload1->id)
				->where('album_id', '=', SmartAlbumType::UNSORTED->value)
				->value('photo_id'),
		);
	}

	/**
	 * S-062-35 (FR-062-16): the viewer's `on_this_day` row was seeded on a
	 * previous day → it is replaced by a photo dated today.
	 */
	public function testSmartOnThisDayStaleCoverIsReplacedByTodaysPhoto(): void
	{
		$this->travelTo(new \DateTimeImmutable('2026-10-03 12:00:00'));
		DB::table('photos')->update(['taken_at' => '2020-05-01 12:00:00', 'taken_key' => '2020-05-01-12', 'month_day_key' => 501]);
		DB::table('photos')->where('id', '=', $this->photo1->id)->update(['taken_at' => '2020-10-03 12:00:00', 'taken_key' => '2020-10-03-12', 'month_day_key' => 1003]);
		$this->seedSmartRow(SmartAlbumType::ON_THIS_DAY, $this->photoUnsorted->id);

		$json = $this->actingAs($this->userMayUpload1)->getJsonV3('Albums/smart')->assertOk()->json();

		self::assertSame($this->photo1->id, $this->smartCover($json, SmartAlbumType::ON_THIS_DAY));
		self::assertSame($this->photo1->id, $this->smartRow(SmartAlbumType::ON_THIS_DAY));
	}

	/**
	 * S-062-36 (FR-062-16): the viewer's `on_this_day` row was seeded on a
	 * previous day and no photo is dated today → no cover, row deleted.
	 */
	public function testSmartOnThisDayStaleCoverWithoutPhotoTodayIsDropped(): void
	{
		$this->travelTo(new \DateTimeImmutable('2026-10-03 12:00:00'));
		DB::table('photos')->update(['taken_at' => '2020-05-01 12:00:00', 'taken_key' => '2020-05-01-12', 'month_day_key' => 501]);
		$this->seedSmartRow(SmartAlbumType::ON_THIS_DAY, $this->photoUnsorted->id);

		$json = $this->actingAs($this->userMayUpload1)->getJsonV3('Albums/smart')->assertOk()->json();

		self::assertNull($this->smartCover($json, SmartAlbumType::ON_THIS_DAY));
		self::assertNull($this->smartRow(SmartAlbumType::ON_THIS_DAY));
	}

	/**
	 * S-062-37 (FR-062-16): the viewer's `recent` row points at a photo that
	 * has since aged past `recent_age` → it is replaced by a recent photo.
	 */
	public function testSmartRecentExpiredCoverIsReplacedByRecentPhoto(): void
	{
		$this->travelTo(new \DateTimeImmutable('2026-10-03 12:00:00'));
		DB::table('photos')->update(['created_at' => '2026-09-01 12:00:00']);
		DB::table('photos')->where('id', '=', $this->photo1->id)->update(['created_at' => '2026-10-03 11:00:00']);
		$this->seedSmartRow(SmartAlbumType::RECENT, $this->photoUnsorted->id);

		$json = $this->actingAs($this->userMayUpload1)->getJsonV3('Albums/smart')->assertOk()->json();

		self::assertSame($this->photo1->id, $this->smartCover($json, SmartAlbumType::RECENT));
		self::assertSame($this->photo1->id, $this->smartRow(SmartAlbumType::RECENT));
	}

	private function seedSmartRow(SmartAlbumType $album, string $photo_id): void
	{
		AlbumUserThumb::query()->updateOrCreate(
			['user_id' => $this->userMayUpload1->id, 'album_id' => $album->value],
			['photo_id' => $photo_id],
		);
	}

	/**
	 * @param array{ids:string[],cover_ids:array<int,string|null>} $json
	 */
	private function smartCover(array $json, SmartAlbumType $album): ?string
	{
		$index = array_search($album->value, $json['ids'], true);
		self::assertNotFalse($index, $album->value . ' must be visible to a may-upload user.');

		return $json['cover_ids'][$index];
	}

	private function smartRow(SmartAlbumType $album): ?string
	{
		return AlbumUserThumb::query()
			->where('user_id', '=', $this->userMayUpload1->id)
			->where('album_id', '=', $album->value)
			->value('photo_id');
	}

	// ── tags (S-062-15) ────────────────────────────────────────────────

	public function testTagsReturnsFlatUnscopedListingWithZeroEagerLoads(): void
	{
		DB::flushQueryLog();
		DB::enableQueryLog();
		$json = $this->actingAs($this->userMayUpload1)->getJsonV3('Albums/tags')->assertOk()->json();
		$log = DB::getQueryLog();
		DB::flushQueryLog();
		DB::disableQueryLog();

		self::assertSame(['ids', 'titles', 'cover_ids', 'owner_ids'], array_keys($json));
		self::assertContains($this->tagAlbum1->id, $json['ids']);

		// Top::queryTagAlbums()'s eager loads (`access_permissions`,
		// `owner`, `userThumbRow.photo.size_variants`) are deliberately
		// dropped for this toBase()-queried endpoint (FR-062-09) — assert
		// their absence directly rather than an easily-miscounted total.
		$eager_load_queries = array_filter($log, fn (array $q): bool => preg_match('/\bphotos\b|album_user_thumbs|size_variants/i', $q['query']) === 1);
		self::assertCount(0, $eager_load_queries, 'Tags listing must not run any of the eager-load queries Top::queryTagAlbums() carries.');
	}

	public function testTagsShowLockedCoverToOwner(): void
	{
		DB::table('tag_albums')->where('id', '=', $this->tagAlbum1->id)->update(['cover_id' => $this->photo1->id]);
		AccessPermission::factory()->public()->visible()->locked()->create(['base_album_id' => $this->tagAlbum1->id]);

		$json = $this->actingAs($this->userMayUpload1)->getJsonV3('Albums/tags')->assertOk()->json();
		$idx = array_search($this->tagAlbum1->id, $json['ids'], true);
		self::assertNotFalse($idx);
		self::assertSame($this->photo1->id, $json['cover_ids'][$idx], 'the owner needs no password');
	}

	public function testTagsRightsNonAdminGetsRealPerRowGrantsAdminGetsAllTrue(): void
	{
		$this->album1->tags()->sync([$this->tag_test->id]);
		AccessPermission::factory()
			->for_user($this->userMayUpload1)
			->visible()
			->grants_edit()
			->create(['base_album_id' => $this->tagAlbum1->id]);

		$non_admin = $this->actingAs($this->userMayUpload1)->getJsonV3('Albums/tags/rights')->assertOk()->json();
		$idx = array_search($this->tagAlbum1->id, $non_admin['ids'], true);
		self::assertNotFalse($idx);
		self::assertTrue($non_admin['grants_edit'][$idx]);

		DB::flushQueryLog();
		DB::enableQueryLog();
		$admin = $this->actingAs($this->admin)->getJsonV3('Albums/tags/rights')->assertOk()->json();
		$log = DB::getQueryLog();
		DB::flushQueryLog();
		DB::disableQueryLog();

		$admin_idx = array_search($this->tagAlbum1->id, $admin['ids'], true);
		self::assertTrue($admin['grants_edit'][$admin_idx]);
		self::assertTrue($admin['grants_download'][$admin_idx]);
		self::assertTrue($admin['grants_delete'][$admin_idx]);

		$join_queries = array_filter($log, fn (array $q): bool => preg_match('/grants_computed_access_permissions/i', $q['query']) === 1);
		self::assertCount(0, $join_queries, 'Admin must never run the grants-join query.');
	}

	/**
	 * S-062-17: renaming one tag album evicts only the `tags` category's
	 * cache entry — a subsequent request for `/Albums/persons` (any scope)
	 * still serves its cached result, unaffected.
	 */
	public function testRenamingATagAlbumEvictsOnlyTagsCacheNotPersons(): void
	{
		config(['features.enable-caching' => true]);
		Configs::set('managed_cache_enabled', '1');
		Configs::set('managed_cache_albums_enabled', '1');
		Configs::set('ai_vision_face_enabled', '1');

		$this->actingAs($this->userMayUpload1)->getJsonV3('Albums/tags')->assertOk();
		$this->actingAs($this->userMayUpload1)->getJsonV3('Albums/persons?scope=own')->assertOk();

		$response = $this->actingAs($this->userMayUpload1)->patchJson('TagAlbum', [
			'album_id' => $this->tagAlbum1->id,
			'title' => 'renamed-title',
			'tags' => ['tag1'],
			'description' => '',
			'photo_sorting_column' => 'title',
			'photo_sorting_order' => 'ASC',
			'copyright' => '',
			'is_pinned' => false,
			'is_and' => true,
			'photo_layout' => null,
			'photo_timeline' => null,
		]);
		$this->assertOk($response);

		DB::flushQueryLog();
		DB::enableQueryLog();
		$this->actingAs($this->userMayUpload1)->getJsonV3('Albums/persons?scope=own')->assertOk();
		$persons_log = DB::getQueryLog();
		DB::flushQueryLog();
		DB::disableQueryLog();

		$persons_join_queries = array_filter($persons_log, fn (array $q): bool => preg_match('/person_albums/i', $q['query']) === 1);
		self::assertCount(0, $persons_join_queries, 'Persons cache must still be warm — tag rename must not have evicted it.');

		$tags_json = $this->actingAs($this->userMayUpload1)->getJsonV3('Albums/tags')->assertOk()->json();
		self::assertContains('renamed-title', $tags_json['titles']);
	}

	// ── persons (S-062-15/26/27) ─────────────────────────────────────

	public function testPersonsEmptyBlockWhenAiVisionFaceDisabled(): void
	{
		Configs::set('ai_vision_face_enabled', '0');

		$json = $this->actingAs($this->userMayUpload1)->getJsonV3('Albums/persons?scope=own')->assertOk()->json();

		self::assertSame(['ids' => [], 'titles' => [], 'cover_ids' => [], 'owner_ids' => []], $json);
	}

	private function createPersonAlbum(User $owner, string $title): string
	{
		Configs::set('ai_vision_enabled', '1');
		Configs::set('ai_vision_face_enabled', '1');
		$person = Person::factory()->create(['name' => $title, 'is_searchable' => true]);
		Face::factory()->for_photo($this->photo1)->for_person($person)->create();

		$response = $this->actingAs($owner)->postJson('PersonAlbum', [
			'title' => $title,
			'persons' => [$person->id],
			'is_and' => false,
		]);
		$this->assertOk($response);

		return $response->getOriginalContent();
	}

	public function testPersonsOwnScopeOnlyReturnsCallersOwnPersonAlbums(): void
	{
		$mine_id = $this->createPersonAlbum($this->userMayUpload1, 'mine');

		$ids = $this->actingAs($this->userMayUpload1)->getJsonV3('Albums/persons?scope=own')->assertOk()->json('ids');

		self::assertSame([$mine_id], $ids);
	}

	public function testPersonsSharedScopeIsOneFlatListNotGroupedByOwner(): void
	{
		$mine_id = $this->createPersonAlbum($this->userMayUpload1, 'mine');
		AccessPermission::factory()->public()->visible()->create(['base_album_id' => $mine_id]);

		$json = $this->actingAs($this->userMayUpload2)->getJsonV3('Albums/persons?scope=shared')->assertOk()->json();

		self::assertSame(['ids', 'titles', 'cover_ids', 'owner_ids'], array_keys($json));
		self::assertSame([$mine_id], $json['ids']);
	}

	public function testPersonsAuthenticatedOmittingScopeReturns422(): void
	{
		$this->assertUnprocessable($this->actingAs($this->userMayUpload1)->getJsonV3('Albums/persons'));
	}

	public function testPersonsGuestScopeOwnReturns422AndNoBucketsRouteExists(): void
	{
		Configs::set('ai_vision_face_enabled', '1');

		$this->assertUnprocessable($this->getJsonV3('Albums/persons?scope=own'));
		// No dedicated /Albums/persons/buckets route exists (NG9) — this URL
		// instead falls through to the generic /Albums/{album_id}/buckets
		// wildcard, treating "persons" as an album_id, which the RandomIDRule
		// rejects with 422 (not the AlbumBucketResource shape a real buckets
		// endpoint would return).
		$this->assertUnprocessable($this->getJsonV3('Albums/persons/buckets'));
	}

	// ── pinned (S-062-15/22/23/24/25) ──────────────────────────────────

	public function testPinnedIncludesSubAlbumsNotRestrictedToRoot(): void
	{
		$parent = Album::factory()->as_root()->owned_by($this->userMayUpload1)->create();
		$pinned_sub = Album::factory()->children_of($parent)->owned_by($this->userMayUpload1)->create();
		DB::table('base_albums')->where('id', '=', $pinned_sub->id)->update(['is_pinned' => true]);

		$ids = $this->actingAs($this->userMayUpload1)->getJsonV3('Albums/pinned?scope=own')->assertOk()->json('ids');

		self::assertSame([$pinned_sub->id], $ids);
	}

	public function testPinnedOwnScopeOnlyReturnsCallersOwnPinnedAlbums(): void
	{
		$mine = Album::factory()->as_root()->owned_by($this->userMayUpload1)->create();
		DB::table('base_albums')->where('id', '=', $mine->id)->update(['is_pinned' => true]);
		$theirs = Album::factory()->as_root()->owned_by($this->userMayUpload2)->create();
		DB::table('base_albums')->where('id', '=', $theirs->id)->update(['is_pinned' => true]);

		$ids = $this->actingAs($this->userMayUpload1)->getJsonV3('Albums/pinned?scope=own')->assertOk()->json('ids');

		self::assertSame([$mine->id], $ids);
	}

	public function testPinnedSharedScopeIsOneFlatListExcludingCallersOwn(): void
	{
		$mine = Album::factory()->as_root()->owned_by($this->userMayUpload1)->create();
		DB::table('base_albums')->where('id', '=', $mine->id)->update(['is_pinned' => true]);
		$theirs = Album::factory()->as_root()->owned_by($this->userMayUpload2)->create();
		DB::table('base_albums')->where('id', '=', $theirs->id)->update(['is_pinned' => true]);
		AccessPermission::factory()->public()->visible()->for_album($theirs)->create();

		$ids = $this->actingAs($this->userMayUpload1)->getJsonV3('Albums/pinned?scope=shared')->assertOk()->json('ids');

		self::assertSame([$theirs->id], $ids);
	}

	public function testPinnedGuestScopeOwnReturns422PublicOnlyOtherwiseNoBucketsRoute(): void
	{
		$theirs = Album::factory()->as_root()->owned_by($this->userMayUpload1)->create();
		DB::table('base_albums')->where('id', '=', $theirs->id)->update(['is_pinned' => true]);
		AccessPermission::factory()->public()->visible()->for_album($theirs)->create();

		$this->assertUnprocessable($this->getJsonV3('Albums/pinned?scope=own'));

		$ids = $this->getJsonV3('Albums/pinned')->assertOk()->json('ids');
		self::assertSame([$theirs->id], $ids);

		// See testPersonsGuestScopeOwnReturns422AndNoBucketsRouteExists() —
		// same wildcard-fallthrough reasoning applies to pinned.
		$this->assertUnprocessable($this->getJsonV3('Albums/pinned/buckets'));
	}

	public function testPinnedAuthenticatedOmittingScopeReturns422(): void
	{
		$this->assertUnprocessable($this->actingAs($this->userMayUpload1)->getJsonV3('Albums/pinned'));
	}
}
