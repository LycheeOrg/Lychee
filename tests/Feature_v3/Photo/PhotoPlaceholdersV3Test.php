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

namespace Tests\Feature_v3\Photo;

use App\Enum\SizeVariantType;
use App\Events\PhotoDeleted;
use App\Events\PhotoSaved;
use App\Jobs\RecomputeAlbumPhotoBucketsJob;
use App\Models\AccessPermission;
use App\Models\Album;
use App\Models\Configs;
use App\Models\Face;
use App\Models\Person;
use App\Models\Photo;
use App\Models\SizeVariant;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Feature_v3\Base\BaseApiWithDataTest;

/**
 * Covers `GET /Albums/{album_id}/Photos/placeholders` (Feature 124,
 * FR-124-01 … 04, S-124-01 … 07, S-124-13, S-124-19).
 */
class PhotoPlaceholdersV3Test extends BaseApiWithDataTest
{
	protected function tearDown(): void
	{
		Configs::set('low_quality_image_placeholder', '1');
		parent::tearDown();
	}

	/**
	 * Gives `$photo` a placeholder row whose base64 is `$base64`.
	 */
	private function withPlaceholder(Photo $photo, string $base64): void
	{
		SizeVariant::factory()->for_photo($photo)->type(SizeVariantType::PLACEHOLDER)->create(['short_path' => $base64]);
	}

	private function placeholdersOf(string $album_id, array $params = []): TestResponse
	{
		return $this->getJsonV3("Albums/{$album_id}/Photos/placeholders", $params);
	}

	/**
	 * Album sorted by `created_at` ascending with year buckets, so display
	 * order follows the creation dates given.
	 *
	 * @param string[] $dates
	 *
	 * @return array{0:Album,1:Photo[]}
	 */
	private function albumWithPhotosCreatedAt(array $dates): array
	{
		DB::table('configs')->where('key', '=', 'sorting_photos_col')->update(['value' => 'created_at']);
		DB::table('configs')->where('key', '=', 'sorting_photos_order')->update(['value' => 'ASC']);
		DB::table('configs')->where('key', '=', 'timeline_photos_granularity')->update(['value' => 'year']);
		$album = Album::factory()->as_root()->owned_by($this->userMayUpload1)->create();
		$photos = [];
		foreach ($dates as $date) {
			$photos[] = Photo::factory()->owned_by($this->userMayUpload1)->in($album)->create(['created_at' => self::noonUtc($date)]);
		}
		new RecomputeAlbumPhotoBucketsJob($album->id)->handle();

		return [$album, $photos];
	}

	/**
	 * Noon UTC, so a date never crosses a year bucket in the test timezone.
	 */
	private static function noonUtc(string $date): Carbon
	{
		return Carbon::parse($date, 'UTC')->setTime(12, 0);
	}

	/**
	 * @return string[] queries of `$call` that read `size_variants`
	 */
	private function sizeVariantQueriesOf(\Closure $call): array
	{
		DB::flushQueryLog();
		DB::enableQueryLog();
		$call();
		$log = DB::getQueryLog();
		DB::flushQueryLog();
		DB::disableQueryLog();

		return array_values(array_map(
			fn (array $q): string => strtolower((string) $q['query']),
			array_filter($log, fn (array $q): bool => str_contains(strtolower((string) $q['query']), 'size_variants')),
		));
	}

	// ── Gates and access (S-124-04, S-124-05) ──────────────────────

	public function testFlagOffReturns403(): void
	{
		config(['features.v8' => false]);
		$this->assertForbidden($this->actingAs($this->admin)->getJsonV3("Albums/{$this->album1->id}/Photos/placeholders"));
	}

	public function testGuestOnPrivateAlbumReturns401(): void
	{
		$this->assertUnauthorized($this->placeholdersOf($this->album1->id));
	}

	public function testUserWithoutAccessReturns403(): void
	{
		$this->assertForbidden($this->actingAs($this->userNoUpload)->getJsonV3("Albums/{$this->album1->id}/Photos/placeholders"));
	}

	public function testUnknownAlbumReturns404(): void
	{
		$this->assertNotFound($this->actingAs($this->admin)->getJsonV3('Albums/abcdefghijklmnopqrstuvwx/Photos/placeholders'));
	}

	public function testPasswordAlbumAnswersOnlyAfterUnlock(): void
	{
		$album = Album::factory()->as_root()->owned_by($this->userMayUpload1)->create();
		$photo = Photo::factory()->owned_by($this->userMayUpload1)->in($album)->create();
		$this->withPlaceholder($photo, 'UExBQ0VIT0xERVI=');
		AccessPermission::factory()->public()->visible()->locked()->for_album($album)->create();

		$this->assertUnauthorized($this->placeholdersOf($album->id));

		$this->assertNoContent($this->postJson('Album::unlock', ['album_id' => $album->id, 'password' => 'password']));

		$response = $this->placeholdersOf($album->id);
		$this->assertOk($response);
		self::assertSame([$photo->id], $response->json('ids'));
	}

	// ── Answer shape (S-124-01, S-124-03) ───────────────────────────

	public function testOwnerGetsParallelArraysInDisplayOrder(): void
	{
		[$album, [$first, $second]] = $this->albumWithPhotosCreatedAt(['2020-01-01', '2021-01-01']);
		$this->withPlaceholder($second, 'U0VDT05E');
		$this->withPlaceholder($first, 'RklSU1Q=');

		$response = $this->actingAs($this->userMayUpload1)->getJsonV3("Albums/{$album->id}/Photos/placeholders");
		$this->assertOk($response);
		$response->assertExactJson([
			'ids' => [$first->id, $second->id],
			'placeholders' => ['RklSU1Q=', 'U0VDT05E'],
		]);
	}

	public function testPhotoWithoutPlaceholderIsLeftOut(): void
	{
		[$album, [$with, $without]] = $this->albumWithPhotosCreatedAt(['2020-01-01', '2021-01-01']);
		$this->withPlaceholder($with, 'V0lUSA==');

		$response = $this->actingAs($this->userMayUpload1)->getJsonV3("Albums/{$album->id}/Photos/placeholders");
		$this->assertOk($response);
		self::assertSame([$with->id], $response->json('ids'));
		self::assertNotContains($without->id, $response->json('ids'));
	}

	/**
	 * A placeholder row not encoded yet still holds its storage path (what
	 * `lychee:encode_placeholders` looks for): its photo is left out, but
	 * still counts in a slice.
	 */
	public function testUnencodedPlaceholderIsLeftOut(): void
	{
		[$album, [$unencoded, $encoded]] = $this->albumWithPhotosCreatedAt(['2020-01-01', '2021-01-01']);
		$this->withPlaceholder($unencoded, 'placeholder/ab/cd/unencoded.webp');
		$this->withPlaceholder($encoded, 'RU5DT0RFRA==');

		$whole = $this->actingAs($this->userMayUpload1)->getJsonV3("Albums/{$album->id}/Photos/placeholders");
		$this->assertOk($whole);
		$whole->assertExactJson(['ids' => [$encoded->id], 'placeholders' => ['RU5DT0RFRA==']]);

		$first = $this->actingAs($this->userMayUpload1)->getJsonV3("Albums/{$album->id}/Photos/placeholders", ['offset' => 0, 'limit' => 1]);
		$this->assertOk($first);
		$first->assertExactJson(['ids' => [], 'placeholders' => []]);
	}

	public function testEmptyAlbumReturnsEmptyArrays(): void
	{
		$response = $this->actingAs($this->admin)->getJsonV3("Albums/{$this->album5->id}/Photos/placeholders");
		$this->assertOk($response);
		$response->assertExactJson(['ids' => [], 'placeholders' => []]);
	}

	// ── Setting off (S-124-02, FR-124-02) ───────────────────────────

	public function testSettingOffAnswersEmptyWithoutReadingSizeVariants(): void
	{
		$this->withPlaceholder($this->photo1, 'T0ZG');
		Configs::set('low_quality_image_placeholder', '0');

		$response = null;
		$queries = $this->sizeVariantQueriesOf(function () use (&$response): void {
			$response = $this->actingAs($this->userMayUpload1)->getJsonV3("Albums/{$this->album1->id}/Photos/placeholders");
		});
		$this->assertOk($response);
		$response->assertExactJson(['ids' => [], 'placeholders' => []]);
		self::assertSame([], array_values(array_filter($queries, fn (string $q): bool => str_contains($q, 'sv_placeholder'))));
	}

	public function testSettingOffStillChecksAccess(): void
	{
		Configs::set('low_quality_image_placeholder', '0');
		$this->assertForbidden($this->actingAs($this->userNoUpload)->getJsonV3("Albums/{$this->album1->id}/Photos/placeholders"));
	}

	// ── Album types and visibility (S-124-06, S-124-07) ─────────────

	public function testRegularAlbumListsOnlyItsOwnPhotos(): void
	{
		$this->withPlaceholder($this->photo1, 'UDE=');
		$this->withPlaceholder($this->subPhoto1, 'U1VC');

		$response = $this->actingAs($this->userMayUpload1)->getJsonV3("Albums/{$this->album1->id}/Photos/placeholders");
		$this->assertOk($response);
		self::assertContains($this->photo1->id, $response->json('ids'));
		self::assertNotContains($this->subPhoto1->id, $response->json('ids'));
	}

	public function testTagAlbum(): void
	{
		$this->withPlaceholder($this->photo1, 'VEFH');
		$this->withPlaceholder($this->photo1b, 'VU5UQUdHRUQ=');

		$response = $this->actingAs($this->userMayUpload1)->getJsonV3("Albums/{$this->tagAlbum1->id}/Photos/placeholders");
		$this->assertOk($response);
		$response->assertExactJson(['ids' => [$this->photo1->id], 'placeholders' => ['VEFH']]);
	}

	public function testSmartAlbumExcludesPhotosOfAlbumsTheViewerCannotAccess(): void
	{
		$this->photo1->is_highlighted = true;
		$this->photo1->save();
		$this->photo3->is_highlighted = true;
		$this->photo3->save();
		$this->withPlaceholder($this->photo1, 'T1dO');
		$this->withPlaceholder($this->photo3, 'T1RIRVI=');

		$response = $this->actingAs($this->userMayUpload1)->getJsonV3('Albums/highlighted/Photos/placeholders');
		$this->assertOk($response);
		$response->assertExactJson(['ids' => [$this->photo1->id], 'placeholders' => ['T1dO']]);
	}

	public function testPersonAlbum(): void
	{
		Configs::set('ai_vision_enabled', '1');
		Configs::set('ai_vision_face_enabled', '1');
		$person = Person::factory()->create(['name' => 'Alice', 'is_searchable' => true]);
		Face::factory()->for_photo($this->photo1)->for_person($person)->create();
		$this->withPlaceholder($this->photo1, 'UEVSU09O');

		$create_response = $this->actingAs($this->userMayUpload1)->postJson('PersonAlbum', [
			'title' => 'person_album_placeholder_test',
			'persons' => [$person->id],
			'is_and' => false,
		]);
		$this->assertOk($create_response);
		$person_album_id = $create_response->getOriginalContent();

		$response = $this->actingAs($this->userMayUpload1)->getJsonV3("Albums/{$person_album_id}/Photos/placeholders");
		$this->assertOk($response);
		$response->assertExactJson(['ids' => [$this->photo1->id], 'placeholders' => ['UEVSU09O']]);
	}

	public function testTimeline(): void
	{
		$this->withPlaceholder($this->photo1, 'VElNRUxJTkU=');

		$response = $this->actingAs($this->userMayUpload1)->getJsonV3('Albums/timeline/Photos/placeholders');
		$this->assertOk($response);
		$index = array_search($this->photo1->id, $response->json('ids'), true);
		self::assertNotFalse($index);
		self::assertSame('VElNRUxJTkU=', $response->json('placeholders')[$index]);
		self::assertNotContains($this->photo3->id, $response->json('ids'));
	}

	// ── bucket_ids[] scope (S-124-13) ───────────────────────────────

	public function testBucketIdsScopeReturnsOnlyThoseBuckets(): void
	{
		[$album, [$p2020, $p2021]] = $this->albumWithPhotosCreatedAt(['2020-06-01', '2021-06-01']);
		$this->withPlaceholder($p2020, 'MjAyMA==');
		$this->withPlaceholder($p2021, 'MjAyMQ==');

		$response = $this->actingAs($this->userMayUpload1)->getJsonV3("Albums/{$album->id}/Photos/placeholders", ['bucket_ids' => ['2021']]);
		$this->assertOk($response);
		$response->assertExactJson(['ids' => [$p2021->id], 'placeholders' => ['MjAyMQ==']]);
	}

	public function testUnknownBucketIdReturnsEmpty(): void
	{
		[$album, [$photo]] = $this->albumWithPhotosCreatedAt(['2020-06-01']);
		$this->withPlaceholder($photo, 'MjAyMA==');

		$response = $this->actingAs($this->userMayUpload1)->getJsonV3("Albums/{$album->id}/Photos/placeholders", ['bucket_ids' => ['1999']]);
		$this->assertOk($response);
		$response->assertExactJson(['ids' => [], 'placeholders' => []]);
	}

	public function testMoreThan300BucketIdsReturns422(): void
	{
		$bucket_ids = array_map(fn (int $i): string => (string) (1000 + $i), range(1, 301));
		$this->assertUnprocessable($this->actingAs($this->userMayUpload1)->getJsonV3("Albums/{$this->album1->id}/Photos/placeholders", ['bucket_ids' => $bucket_ids]));
	}

	public function testNonStringBucketIdReturns422(): void
	{
		$this->assertUnprocessable($this->actingAs($this->userMayUpload1)->getJsonV3("Albums/{$this->album1->id}/Photos/placeholders", ['bucket_ids' => [['nested']]]));
	}

	// ── offset/limit slices (S-124-19) ──────────────────────────────

	public function testSliceCountsPhotosWithoutPlaceholder(): void
	{
		[$album, [$p1, $p2, $p3]] = $this->albumWithPhotosCreatedAt(['2020-01-01', '2021-01-01', '2022-01-01']);
		$this->withPlaceholder($p1, 'UDE=');
		$this->withPlaceholder($p3, 'UDM=');

		$first = $this->actingAs($this->userMayUpload1)->getJsonV3("Albums/{$album->id}/Photos/placeholders", ['offset' => 0, 'limit' => 2]);
		$this->assertOk($first);
		$first->assertExactJson(['ids' => [$p1->id], 'placeholders' => ['UDE=']]);

		$second = $this->actingAs($this->userMayUpload1)->getJsonV3("Albums/{$album->id}/Photos/placeholders", ['offset' => 2, 'limit' => 2]);
		$this->assertOk($second);
		$second->assertExactJson(['ids' => [$p3->id], 'placeholders' => ['UDM=']]);
		self::assertNotContains($p2->id, $second->json('ids'));
	}

	public function testSliceWithinABucket(): void
	{
		[$album, [$jan, $feb, $mar, $next_year]] = $this->albumWithPhotosCreatedAt(['2021-01-01', '2021-02-01', '2021-03-01', '2022-01-01']);
		foreach ([$jan, $feb, $mar, $next_year] as $photo) {
			$this->withPlaceholder($photo, base64_encode($photo->id));
		}

		$response = $this->actingAs($this->userMayUpload1)->getJsonV3("Albums/{$album->id}/Photos/placeholders", ['bucket_ids' => ['2021'], 'offset' => 1, 'limit' => 1]);
		$this->assertOk($response);
		$response->assertExactJson(['ids' => [$feb->id], 'placeholders' => [base64_encode($feb->id)]]);
	}

	public function testOffsetWithoutLimitReturnsTheRestOfTheScope(): void
	{
		[$album, [$p1, $p2, $p3]] = $this->albumWithPhotosCreatedAt(['2020-01-01', '2021-01-01', '2022-01-01']);
		foreach ([$p1, $p2, $p3] as $photo) {
			$this->withPlaceholder($photo, base64_encode($photo->id));
		}

		$response = $this->actingAs($this->userMayUpload1)->getJsonV3("Albums/{$album->id}/Photos/placeholders", ['offset' => 1]);
		$this->assertOk($response);
		self::assertSame([$p2->id, $p3->id], $response->json('ids'));
	}

	public function testInvalidSliceParametersReturn422(): void
	{
		foreach ([['limit' => 0], ['limit' => 1001], ['offset' => -1], ['limit' => 'abc'], ['offset' => 'abc']] as $params) {
			$this->assertUnprocessable($this->actingAs($this->userMayUpload1)->getJsonV3("Albums/{$this->album1->id}/Photos/placeholders", $params));
		}
	}

	// ── Query count (NFR-124-01) ────────────────────────────────────

	public function testOneSizeVariantQueryWhateverThePhotoCount(): void
	{
		[$album, $photos] = $this->albumWithPhotosCreatedAt(['2020-01-01', '2020-02-01', '2021-01-01', '2022-01-01', '2023-01-01']);
		foreach ($photos as $photo) {
			$this->withPlaceholder($photo, base64_encode($photo->id));
		}

		$queries = $this->sizeVariantQueriesOf(fn () => $this->assertOk($this->actingAs($this->userMayUpload1)->getJsonV3("Albums/{$album->id}/Photos/placeholders")));
		self::assertCount(1, $queries, 'Expected exactly one query reading size_variants, never one per photo.');
	}

	// ── Managed cache (FR-124-04) ───────────────────────────────────

	private function enableManagedCache(): void
	{
		config(['features.enable-caching' => true]);
		Configs::set('managed_cache_enabled', '1');
		Configs::set('managed_cache_albums_enabled', '1');
	}

	public function testCacheHitReadsNoSizeVariants(): void
	{
		$this->enableManagedCache();
		[$album, [$photo]] = $this->albumWithPhotosCreatedAt(['2020-01-01']);
		$this->withPlaceholder($photo, 'Q0FDSEU=');

		$this->assertOk($this->actingAs($this->userMayUpload1)->getJsonV3("Albums/{$album->id}/Photos/placeholders"));
		$queries = $this->sizeVariantQueriesOf(fn () => $this->assertOk($this->actingAs($this->userMayUpload1)->getJsonV3("Albums/{$album->id}/Photos/placeholders")));
		self::assertSame([], $queries, 'A cache hit must not read size_variants again.');
	}

	public function testDifferentSlicesAreDifferentCacheEntries(): void
	{
		$this->enableManagedCache();
		[$album, [$p1, $p2]] = $this->albumWithPhotosCreatedAt(['2020-01-01', '2021-01-01']);
		$this->withPlaceholder($p1, 'UDE=');
		$this->withPlaceholder($p2, 'UDI=');

		$first = $this->actingAs($this->userMayUpload1)->getJsonV3("Albums/{$album->id}/Photos/placeholders", ['offset' => 0, 'limit' => 1]);
		$second = $this->actingAs($this->userMayUpload1)->getJsonV3("Albums/{$album->id}/Photos/placeholders", ['offset' => 1, 'limit' => 1]);
		self::assertSame([$p1->id], $first->json('ids'));
		self::assertSame([$p2->id], $second->json('ids'));
	}

	public function testCacheEvictedWhenAPhotoIsSaved(): void
	{
		$this->enableManagedCache();
		[$album, [$photo]] = $this->albumWithPhotosCreatedAt(['2020-01-01']);
		$this->withPlaceholder($photo, 'QkVGT1JF');
		self::assertSame([$photo->id], $this->actingAs($this->userMayUpload1)->getJsonV3("Albums/{$album->id}/Photos/placeholders")->json('ids'));

		$new_photo = Photo::factory()->owned_by($this->userMayUpload1)->in($album)->create(['created_at' => self::noonUtc('2021-01-01')]);
		$this->withPlaceholder($new_photo, 'QUZURVI=');
		PhotoSaved::dispatch([$new_photo->id]);
		new RecomputeAlbumPhotoBucketsJob($album->id)->handle();

		self::assertSame([$photo->id, $new_photo->id], $this->actingAs($this->userMayUpload1)->getJsonV3("Albums/{$album->id}/Photos/placeholders")->json('ids'));
	}

	public function testCacheEvictedWhenAPhotoIsDeleted(): void
	{
		$this->enableManagedCache();
		[$album, [$kept, $deleted]] = $this->albumWithPhotosCreatedAt(['2020-01-01', '2021-01-01']);
		$this->withPlaceholder($kept, 'S0VQVA==');
		$this->withPlaceholder($deleted, 'R09ORQ==');
		self::assertCount(2, $this->actingAs($this->userMayUpload1)->getJsonV3("Albums/{$album->id}/Photos/placeholders")->json('ids'));

		DB::table('photo_album')->where('photo_id', '=', $deleted->id)->delete();
		PhotoDeleted::dispatch($album->id);

		self::assertSame([$kept->id], $this->actingAs($this->userMayUpload1)->getJsonV3("Albums/{$album->id}/Photos/placeholders")->json('ids'));
	}

	public function testSettingIsReadBeforeTheCache(): void
	{
		$this->enableManagedCache();
		[$album, [$photo]] = $this->albumWithPhotosCreatedAt(['2020-01-01']);
		$this->withPlaceholder($photo, 'T04=');
		self::assertSame([$photo->id], $this->actingAs($this->userMayUpload1)->getJsonV3("Albums/{$album->id}/Photos/placeholders")->json('ids'));

		Configs::set('low_quality_image_placeholder', '0');

		$this->actingAs($this->userMayUpload1)->getJsonV3("Albums/{$album->id}/Photos/placeholders")->assertExactJson(['ids' => [], 'placeholders' => []]);
	}
}
