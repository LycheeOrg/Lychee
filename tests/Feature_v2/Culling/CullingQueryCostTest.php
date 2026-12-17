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

namespace Tests\Feature_v2\Culling;

use App\Constants\PhotoAlbum as PA;
use App\Enum\CullStatus;
use App\Models\AccessPermission;
use App\Models\Album;
use App\Models\Configs;
use App\Models\Photo;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Feature_v2\Base\BaseApiWithDataTest;
use Tests\Traits\RequirePro;

/**
 * Feature 129, NFR-129-05: the highlight and cull rights and the culling
 * values are resolved once per album, never per photo.
 */
class CullingQueryCostTest extends BaseApiWithDataTest
{
	use RequirePro;

	protected function setUp(): void
	{
		parent::setUp();
		// FR-129-21: culling is off by default (Q-129-42).
		Configs::set('culling_enabled', true);
		$this->requirePro();
	}

	protected function tearDown(): void
	{
		Configs::set('culling_enabled', false);
		$this->resetPro();
		parent::tearDown();
	}

	public function testAlbumPhotosCostDoesNotGrowWithPhotoCount(): void
	{
		$editor = User::factory()->create();
		$small = $this->culledAlbum(3, $editor);
		$large = $this->culledAlbum(13, $editor);

		foreach (['owner' => $this->userMayUpload1, 'edit grant' => $editor, 'admin' => $this->admin] as $who => $user) {
			// Both warmed alike, so caches answer the same way for each.
			$this->actingAs($user);
			$this->photosOf($small);
			$this->photosOf($large);

			$cost_small = $this->queriesFor(fn () => $this->photosOf($small));
			$cost_large = $this->queriesFor(fn () => $this->photosOf($large));

			self::assertSame($cost_small, $cost_large, $who);
		}
	}

	public function testAlbumHeadRightsCostDoesNotGrowWithPhotoCount(): void
	{
		$small = $this->culledAlbum(3);
		$large = $this->culledAlbum(13);
		$this->actingAs($this->userMayUpload1);
		$this->headOf($small);
		$this->headOf($large);

		self::assertSame($this->queriesFor(fn () => $this->headOf($small)), $this->queriesFor(fn () => $this->headOf($large)));
	}

	/**
	 * Q-129-30: album-scoped search reads the album rows of its page in one
	 * query. Cold on purpose: no earlier request may have read them.
	 */
	public function testAlbumScopedSearchReadsTheAlbumRowsOnce(): void
	{
		$album = $this->culledAlbum(13);
		$this->actingAs($this->userMayUpload1);

		DB::flushQueryLog();
		DB::enableQueryLog();
		$this->searchIn($album);
		$log = DB::getQueryLog();
		DB::flushQueryLog();
		DB::disableQueryLog();

		$row_reads = array_filter($log, fn (array $q): bool => preg_match('/from [`"]photo_album[`"] where/', strtolower((string) $q['query'])) === 1);
		self::assertCount(1, $row_reads);
	}

	/**
	 * An album of the owner whose photos all carry culling values, shared
	 * with `$editor` through `grants_edit` when given (who receives the values under `editor`).
	 */
	private function culledAlbum(int $count, ?User $editor = null): Album
	{
		$album = Album::factory()->as_root()->owned_by($this->userMayUpload1)->create();
		Photo::factory()->count($count)->owned_by($this->userMayUpload1)->with_title('culled')->in($album)->create();
		DB::table(PA::PHOTO_ALBUM)->where(PA::ALBUM_ID, '=', $album->id)->update(['cull_status' => CullStatus::PICKED->value, 'colour_label' => 'red', 'is_highlighted' => true]);
		if ($editor !== null) {
			AccessPermission::factory()->for_user($editor)->for_album($album)->visible()->grants_full_photo()->create(['grants_edit' => true]);
		}

		return $album;
	}

	private function photosOf(Album $album): void
	{
		$response = $this->getJsonWithData('Album::photos', ['album_id' => $album->id]);
		$this->assertOk($response);
		self::assertSame(CullStatus::PICKED->value, $response->json('photos.0.cull_status'));
	}

	private function searchIn(Album $album): void
	{
		$response = $this->getJsonWithData('Search', ['album_id' => $album->id, 'terms' => base64_encode('culled')]);
		$this->assertOk($response);
		self::assertSame(CullStatus::PICKED->value, $response->json('photos.0.cull_status'));
	}

	private function headOf(Album $album): void
	{
		$response = $this->getJsonWithData('Album::head', ['album_id' => $album->id]);
		$this->assertOk($response);
		self::assertTrue($response->json('resource.rights.can_cull'));
	}

	private function queriesFor(callable $request): int
	{
		DB::flushQueryLog();
		DB::enableQueryLog();
		$request();
		$count = count(DB::getQueryLog());
		DB::flushQueryLog();
		DB::disableQueryLog();

		return $count;
	}
}
