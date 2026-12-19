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

namespace Tests\Feature_v2\Statistics;

use App\Enum\SizeVariantType;
use App\Models\AccessPermission;
use App\Models\Album;
use App\Models\User;
use App\Policies\AlbumPolicy;
use Illuminate\Support\Facades\DB;
use Tests\Feature_v2\Base\BaseApiWithDataTest;

/**
 * The statistics of an album only cover the album and the sub-albums the
 * user can browse to from it: a grant on an album never spills over to its
 * sub-albums.
 *
 * album1 (owned by userMayUpload1, shared with userMayUpload2)
 * ├─ subAlbum1         private
 * │  └─ blockedChild   public, but below the private subAlbum1
 * ├─ publicChild       public
 * ├─ linkChild         public, link required
 * │  └─ linkGrandChild public
 * └─ passwordChild     public, password protected
 *
 * Each album gets a distinct power of two as its number of photos and as its
 * size, so a sum tells which albums were counted.
 */
class AlbumScopedStatisticsAccessTest extends BaseApiWithDataTest
{
	private Album $publicChild;
	private Album $blockedChild;
	private Album $linkChild;
	private Album $linkGrandChild;
	private Album $passwordChild;

	protected function setUp(): void
	{
		parent::setUp();
		$this->requireSe();

		$this->publicChild = $this->childOf($this->album1);
		AccessPermission::factory()->public()->visible()->for_album($this->publicChild)->create();

		$this->blockedChild = $this->childOf($this->subAlbum1);
		AccessPermission::factory()->public()->visible()->for_album($this->blockedChild)->create();

		$this->linkChild = $this->childOf($this->album1);
		AccessPermission::factory()->public()->for_album($this->linkChild)->create();

		$this->linkGrandChild = $this->childOf($this->linkChild);
		AccessPermission::factory()->public()->visible()->for_album($this->linkGrandChild)->create();

		$this->passwordChild = $this->childOf($this->album1);
		AccessPermission::factory()->public()->visible()->locked()->for_album($this->passwordChild)->create();

		$this->setStatistics($this->album1, 1);
		$this->setStatistics($this->subAlbum1, 2);
		$this->setStatistics($this->blockedChild, 4);
		$this->setStatistics($this->publicChild, 8);
		$this->setStatistics($this->linkChild, 16);
		$this->setStatistics($this->linkGrandChild, 32);
		$this->setStatistics($this->passwordChild, 64);
	}

	public function testSharedUserListsOnlyBrowsableSubAlbums(): void
	{
		$response = $this->actingAs($this->userMayUpload2)->getJson('Statistics::albumSpace?album_id=' . $this->album1->id);
		$this->assertOk($response);

		self::assertSame([$this->album1->id, $this->publicChild->id], array_column($response->json(), 'id'));
		self::assertSame([$this->album1->title, $this->publicChild->title], array_column($response->json(), 'title'));
		self::assertSame([1, 0], array_column($response->json(), 'num_descendants'));
		self::assertSame([1, 8], array_column($response->json(), 'size'));
		self::assertSame([1, 8], array_column($response->json(), 'num_photos'));
	}

	public function testSharedUserTotalCountsOnlyBrowsableSubAlbums(): void
	{
		$response = $this->actingAs($this->userMayUpload2)->getJson('Statistics::totalAlbumSpace?album_id=' . $this->album1->id);
		$this->assertOk($response);

		self::assertCount(1, $response->json());
		self::assertSame($this->album1->id, $response->json()[0]['id']);
		self::assertSame(1 + 8, $response->json()[0]['size']);
		self::assertSame(1 + 8, $response->json()[0]['num_photos']);
		self::assertSame(1, $response->json()[0]['num_descendants']);
	}

	public function testSharedUserSizeVariantsCountOnlyBrowsableSubAlbums(): void
	{
		$response = $this->actingAs($this->userMayUpload2)->getJson('Statistics::sizeVariantSpace?album_id=' . $this->album1->id);
		$this->assertOk($response);

		self::assertSame([SizeVariantType::ORIGINAL->value], array_column($response->json(), 'type'));
		self::assertSame([1 + 8], array_column($response->json(), 'size'));
	}

	public function testUnlockedPasswordSubAlbumIsCounted(): void
	{
		$this->withSession([AlbumPolicy::UNLOCKED_ALBUMS_SESSION_KEY => [$this->passwordChild->id]]);

		$response = $this->actingAs($this->userMayUpload2)->getJson('Statistics::albumSpace?album_id=' . $this->album1->id);
		$this->assertOk($response);
		self::assertSame([$this->album1->id, $this->publicChild->id, $this->passwordChild->id], array_column($response->json(), 'id'));

		$response = $this->actingAs($this->userMayUpload2)->getJson('Statistics::totalAlbumSpace?album_id=' . $this->album1->id);
		$this->assertOk($response);
		self::assertSame(1 + 8 + 64, $response->json()[0]['size']);
		self::assertSame(2, $response->json()[0]['num_descendants']);
	}

	public function testLinkRequiredAlbumOpenedByIdListsItsBrowsableSubAlbums(): void
	{
		$response = $this->actingAs($this->userMayUpload2)->getJson('Statistics::albumSpace?album_id=' . $this->linkChild->id);
		$this->assertOk($response);
		self::assertSame([$this->linkChild->id, $this->linkGrandChild->id], array_column($response->json(), 'id'));

		$response = $this->actingAs($this->userMayUpload2)->getJson('Statistics::totalAlbumSpace?album_id=' . $this->linkChild->id);
		$this->assertOk($response);
		self::assertSame(16 + 32, $response->json()[0]['size']);
		self::assertSame(1, $response->json()[0]['num_descendants']);
	}

	public function testSharedUserCannotOpenPrivateSubAlbumStatistics(): void
	{
		$response = $this->actingAs($this->userMayUpload2)->getJson('Statistics::albumSpace?album_id=' . $this->subAlbum1->id);
		$this->assertForbidden($response);

		$response = $this->actingAs($this->userMayUpload2)->getJson('Statistics::totalAlbumSpace?album_id=' . $this->subAlbum1->id);
		$this->assertForbidden($response);

		$response = $this->actingAs($this->userMayUpload2)->getJson('Statistics::sizeVariantSpace?album_id=' . $this->subAlbum1->id);
		$this->assertForbidden($response);
	}

	public function testOwnerSeesEverySubAlbum(): void
	{
		$this->assertSeesEverySubAlbum($this->userMayUpload1);
	}

	public function testAdminSeesEverySubAlbum(): void
	{
		$this->assertSeesEverySubAlbum($this->admin);
	}

	private function assertSeesEverySubAlbum(User $user): void
	{
		$response = $this->actingAs($user)->getJson('Statistics::albumSpace?album_id=' . $this->album1->id);
		$this->assertOk($response);
		$ids = array_column($response->json(), 'id');
		self::assertCount(7, $ids);
		self::assertSame($this->album1->id, $ids[0]);
		self::assertEqualsCanonicalizing(
			[$this->album1->id, $this->subAlbum1->id, $this->blockedChild->id, $this->publicChild->id, $this->linkChild->id, $this->linkGrandChild->id, $this->passwordChild->id],
			$ids,
		);
		$num_descendants = array_column($response->json(), 'num_descendants', 'id');
		self::assertSame(6, $num_descendants[$this->album1->id]);
		self::assertSame(1, $num_descendants[$this->subAlbum1->id]);
		self::assertSame(1, $num_descendants[$this->linkChild->id]);
		self::assertSame(0, $num_descendants[$this->publicChild->id]);

		$response = $this->actingAs($user)->getJson('Statistics::totalAlbumSpace?album_id=' . $this->album1->id);
		$this->assertOk($response);
		self::assertSame(127, $response->json()[0]['size']);
		self::assertSame(127, $response->json()[0]['num_photos']);
		self::assertSame(6, $response->json()[0]['num_descendants']);

		$response = $this->actingAs($user)->getJson('Statistics::sizeVariantSpace?album_id=' . $this->album1->id);
		$this->assertOk($response);
		self::assertSame([127], array_column($response->json(), 'size'));
	}

	private function childOf(Album $parent): Album
	{
		return Album::factory()->children_of($parent)->owned_by($this->userMayUpload1)->create();
	}

	/**
	 * Sets the album's own number of photos and its own size (as originals) to `$value`.
	 */
	private function setStatistics(Album $album, int $value): void
	{
		DB::table('albums')->where('id', '=', $album->id)->update(['num_photos' => $value]);
		DB::table('album_size_statistics')->updateOrInsert(
			['album_id' => $album->id],
			[
				'size_raw' => 0,
				'size_thumb' => 0,
				'size_thumb2x' => 0,
				'size_small' => 0,
				'size_small2x' => 0,
				'size_medium' => 0,
				'size_medium2x' => 0,
				'size_original' => $value,
			],
		);
	}
}
