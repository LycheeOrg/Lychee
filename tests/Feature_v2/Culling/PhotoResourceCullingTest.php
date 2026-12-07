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
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Feature_v2\Base\BaseApiWithDataTest;
use Tests\Traits\RequirePro;

/**
 * Feature 129, FR-129-08, API-129-10, API-129-12, T-129-19: `PhotoResource`
 * reads the album row when it has a regular album.
 */
class PhotoResourceCullingTest extends BaseApiWithDataTest
{
	use RequirePro;

	public function setUp(): void
	{
		parent::setUp();
		$this->requirePro();
		$y = Album::factory()->as_root()->owned_by($this->userMayUpload1)->create();
		$this->photo1->albums()->attach($y->id);
		// photo1: picked and green in album1, highlighted in album y only.
		DB::table(PA::PHOTO_ALBUM)->where(PA::PHOTO_ID, '=', $this->photo1->id)->where(PA::ALBUM_ID, '=', $this->album1->id)
			->update(['cull_status' => CullStatus::PICKED->value, 'colour_label' => 'green']);
		DB::table(PA::PHOTO_ALBUM)->where(PA::PHOTO_ID, '=', $this->photo1->id)->where(PA::ALBUM_ID, '=', $y->id)
			->update(['is_highlighted' => true]);
		DB::table('photos')->where('id', '=', $this->photo1->id)->update(['is_highlighted' => true]);
	}

	public function tearDown(): void
	{
		$this->resetPro();
		parent::tearDown();
	}

	public function testV2AlbumListingCarriesTheAlbumRow(): void
	{
		$response = $this->actingAs($this->userMayUpload1)->getJsonWithData('Album::photos', ['album_id' => $this->album1->id]);
		$this->assertOk($response);
		$photo = collect($response->json('photos'))->firstWhere('id', $this->photo1->id);
		self::assertFalse($photo['is_highlighted']);
		self::assertSame(CullStatus::PICKED->value, $photo['cull_status']);
		self::assertSame('green', $photo['colour_label']);
	}

	public function testVisitorGetsNullCullingFields(): void
	{
		$viewer = User::factory()->create();
		AccessPermission::factory()->for_user($viewer)->for_album($this->album1)->visible()->create(['grants_highlight' => true]);

		$response = $this->actingAs($viewer)->getJsonWithData('Album::photos', ['album_id' => $this->album1->id]);
		$this->assertOk($response);
		$photo = collect($response->json('photos'))->firstWhere('id', $this->photo1->id);
		self::assertFalse($photo['is_highlighted']);
		self::assertNull($photo['cull_status']);
		self::assertNull($photo['colour_label']);
	}

	/**
	 * Q-129-28: reading the stored values does not depend on the edition.
	 */
	public function testNonProCuratorStillGetsTheCullingFields(): void
	{
		$this->resetPro();

		$response = $this->actingAs($this->userMayUpload1)->getJsonWithData('Album::photos', ['album_id' => $this->album1->id]);
		$this->assertOk($response);
		$photo = collect($response->json('photos'))->firstWhere('id', $this->photo1->id);
		self::assertSame(CullStatus::PICKED->value, $photo['cull_status']);
		self::assertSame('green', $photo['colour_label']);
	}

	public function testSmartAlbumUsesTheDerivedValueWithNullCulling(): void
	{
		$response = $this->actingAs($this->userMayUpload1)->getJsonWithData('Album::photos', ['album_id' => 'highlighted']);
		$this->assertOk($response);
		$photo = collect($response->json('photos'))->firstWhere('id', $this->photo1->id);
		self::assertTrue($photo['is_highlighted']);
		self::assertNull($photo['cull_status']);
		self::assertNull($photo['colour_label']);
	}

	public function testRotateResponseCarriesTheAlbumRow(): void
	{
		$response = $this->actingAs($this->userMayUpload1)->patchJson('Photo', [
			'photo_id' => $this->photo1->id,
			'from_id' => $this->album1->id,
			'title' => 'renamed',
			'description' => '',
			'tags' => [],
			'license' => 'none',
			'upload_date' => $this->photo1->created_at->toIso8601String(),
			'taken_at' => null,
		]);
		$this->assertOk($response);
		$response->assertJsonPath('is_highlighted', false);
		$response->assertJsonPath('cull_status', CullStatus::PICKED->value);
	}
}
