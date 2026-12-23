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

use App\Actions\Photo\LiveVideo;
use App\Enum\SizeVariantType;
use App\Enum\StorageDiskType;
use App\Models\Configs;
use App\Models\SizeVariant;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Feature_v3\Base\BaseApiWithDataTest;

/**
 * Live photo flags and URLs on the v3 tiers (Feature 121, FR-121-01, FR-121-02, NFR-121-02, S-121-01..07).
 *
 * `subPhoto4` gets a live video; `perm44` (public, on `subAlbum4`) grants
 * full-photo access or not.
 */
class LivePhotoAccessV3Test extends BaseApiWithDataTest
{
	private const LIVE_PATH = 'original/ab/cd/stem.mov';

	protected function setUp(): void
	{
		parent::setUp();
		Configs::set('grants_full_photo_access', '1');
		Configs::set('search_public', '1');
		Configs::set('timeline_photos_public', '1');
		resolve(LiveVideo::class)->attach($this->subPhoto4, self::LIVE_PATH, StorageDiskType::LOCAL, 1000, str_repeat('a', 40));
	}

	public function testRatiosHideTheFlagWithoutFullPhotoAccess(): void
	{
		$this->setAlbumGrant(false);
		self::assertFalse($this->flagIn($this->getJsonV3("Albums/{$this->subAlbum4->id}/Photos")));

		$this->setAlbumGrant(true);
		self::assertTrue($this->flagIn($this->getJsonV3("Albums/{$this->subAlbum4->id}/Photos")));
	}

	public function testRatiosShowTheFlagToOwnerAndAdmin(): void
	{
		$this->setAlbumGrant(false);

		self::assertTrue($this->flagIn($this->actingAs($this->userLocked)->getJsonV3("Albums/{$this->subAlbum4->id}/Photos")));
		self::assertTrue($this->flagIn($this->actingAs($this->admin)->getJsonV3("Albums/{$this->subAlbum4->id}/Photos")));
	}

	public function testOneGrantingAlbumIsEnough(): void
	{
		$this->setAlbumGrant(false);
		$this->perm4->grants_full_photo_access = true;
		$this->perm4->save();
		$this->subPhoto4->albums()->attach($this->album4->id);

		self::assertTrue($this->flagIn($this->getJsonV3("Albums/{$this->subAlbum4->id}/Photos")));
		self::assertNotNull($this->urlIn($this->getJsonV3("Albums/{$this->subAlbum4->id}/Photos/details", ['photo_ids' => [$this->subPhoto4->id]])));
	}

	public function testDetailsHideTheUrlWithoutFullPhotoAccess(): void
	{
		$details = fn (): TestResponse => $this->getJsonV3("Albums/{$this->subAlbum4->id}/Photos/details", ['photo_ids' => [$this->subPhoto4->id]]);

		$this->setAlbumGrant(false);
		self::assertNull($this->urlIn($details()));

		$this->setAlbumGrant(true);
		self::assertStringEndsWith('stem.mov', (string) $this->urlIn($details()));
	}

	public function testLoggedInUserWithoutFullPhotoAccessGetsNoUrl(): void
	{
		$this->setAlbumGrant(false);

		self::assertNull($this->urlIn($this->actingAs($this->userMayUpload1)->getJsonV3("Albums/{$this->subAlbum4->id}/Photos/details", ['photo_ids' => [$this->subPhoto4->id]])));
	}

	public function testSearchHidesFlagAndUrlWithoutFullPhotoAccess(): void
	{
		$terms = base64_encode('CR_');

		$this->setAlbumGrant(false);
		self::assertFalse($this->flagIn($this->getJsonV3('Search/Photos', ['terms' => $terms])));
		self::assertNull($this->urlIn($this->getJsonV3('Search/Photos/details', ['terms' => $terms, 'photo_ids' => [$this->subPhoto4->id]])));

		$this->setAlbumGrant(true);
		self::assertTrue($this->flagIn($this->getJsonV3('Search/Photos', ['terms' => $terms])));
		self::assertNotNull($this->urlIn($this->getJsonV3('Search/Photos/details', ['terms' => $terms, 'photo_ids' => [$this->subPhoto4->id]])));
	}

	public function testTimelineHidesTheFlagWithoutFullPhotoAccess(): void
	{
		$this->setAlbumGrant(false);
		self::assertFalse($this->flagIn($this->getJsonV3('Albums/timeline/Photos')));

		$this->setAlbumGrant(true);
		self::assertTrue($this->flagIn($this->getJsonV3('Albums/timeline/Photos')));
	}

	public function testNoGrantsQueryWithoutLivePhotos(): void
	{
		SizeVariant::query()->where('photo_id', '=', $this->subPhoto4->id)->where('type', '=', SizeVariantType::LIVE)->delete();

		self::assertSame(0, $this->grantsQueries(fn () => $this->getJsonV3("Albums/{$this->subAlbum4->id}/Photos")->assertOk()));
		self::assertSame(0, $this->grantsQueries(fn () => $this->getJsonV3('Search/Photos', ['terms' => base64_encode('CR_')])->assertOk()));
	}

	public function testOneGrantsQueryWithLivePhotos(): void
	{
		self::assertSame(1, $this->grantsQueries(fn () => $this->getJsonV3("Albums/{$this->subAlbum4->id}/Photos")->assertOk()));
		self::assertSame(1, $this->grantsQueries(fn () => $this->getJsonV3('Search/Photos', ['terms' => base64_encode('CR_')])->assertOk()));
	}

	private function setAlbumGrant(bool $granted): void
	{
		$this->perm44->grants_full_photo_access = $granted;
		$this->perm44->save();
	}

	private function flagIn(TestResponse $response): bool
	{
		$this->assertOk($response);
		$index = $this->indexOf($response);

		return $response->json("is_live_photos.{$index}");
	}

	private function urlIn(TestResponse $response): ?string
	{
		$this->assertOk($response);
		$index = $this->indexOf($response);

		self::assertNull($response->json('live_photo_urls'), 'the array is gone (Feature 137, FR-137-10)');

		return $response->json("size_variants.{$index}.live.url");
	}

	private function indexOf(TestResponse $response): int
	{
		$index = array_search($this->subPhoto4->id, $response->json('ids') ?? [], true);
		self::assertIsInt($index, 'subPhoto4 is listed');

		return $index;
	}

	/**
	 * Number of `ResolvesPhotoGrants` queries (grouped grants over `photo_album`) run by `$request`.
	 */
	private function grantsQueries(callable $request): int
	{
		DB::flushQueryLog();
		DB::enableQueryLog();
		$request();
		$log = DB::getQueryLog();
		DB::disableQueryLog();

		$grants = array_filter(
			array_map(fn (array $q): string => str_replace(['"', '`'], '', $q['query']), $log),
			fn (string $sql): bool => str_contains($sql, 'as grants_full_photo_access') && str_contains($sql, 'group by photo_album.photo_id'),
		);

		return count($grants);
	}
}
