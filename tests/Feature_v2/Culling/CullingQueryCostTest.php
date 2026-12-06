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

	public function setUp(): void
	{
		parent::setUp();
		$this->requirePro();
	}

	public function tearDown(): void
	{
		$this->resetPro();
		parent::tearDown();
	}

	public function testAlbumPhotosCostDoesNotGrowWithPhotoCount(): void
	{
		$culler = User::factory()->create();
		$small = $this->culledAlbum(3, $culler);
		$large = $this->culledAlbum(13, $culler);

		foreach (['owner' => $this->userMayUpload1, 'cull grant' => $culler, 'admin' => $this->admin] as $who => $user) {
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
	 * An album of the owner whose photos all carry culling values, shared
	 * with `$culler` through `grants_cull` when given.
	 */
	private function culledAlbum(int $count, ?User $culler = null): Album
	{
		$album = Album::factory()->as_root()->owned_by($this->userMayUpload1)->create();
		Photo::factory()->count($count)->owned_by($this->userMayUpload1)->in($album)->create();
		DB::table(PA::PHOTO_ALBUM)->where(PA::ALBUM_ID, '=', $album->id)->update(['cull_status' => CullStatus::PICKED->value, 'colour_label' => 'red', 'is_highlighted' => true]);
		if ($culler !== null) {
			AccessPermission::factory()->for_user($culler)->for_album($album)->visible()->grants_full_photo()->create(['grants_cull' => true]);
		}

		return $album;
	}

	private function photosOf(Album $album): void
	{
		$response = $this->getJsonWithData('Album::photos', ['album_id' => $album->id]);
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
