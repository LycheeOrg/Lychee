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

namespace Tests\Feature_v2\Album;

use App\Jobs\RecomputeAlbumStatsJob;
use App\Models\AccessPermission;
use App\Models\Album;
use App\Models\Configs;
use App\Models\Photo;
use Tests\Feature_v2\Base\BaseApiWithDataTest;

class AlbumsTest extends BaseApiWithDataTest
{
	public function testGetAnon(): void
	{
		$response = $this->getJson('Albums');
		$this->assertOk($response);
		self::assertCount(0, $response->json('smart_albums'));
		$response->assertSee($this->album4->id);
		$response->assertJson([
			'smart_albums' => [],
			'tag_albums' => [],
			'albums' => [
				[
					'id' => $this->album4->id,
					'title' => $this->album4->title,
					'thumb' => [
						'id' => $this->photo4->id,
					],
					'is_nsfw' => false,
					'is_public' => true,
					'is_password_required' => false,
					'is_tag_album' => false,
					'has_subalbum' => true,
				],
			],
			'shared_albums' => [],
			'config' => [
				'is_search_accessible' => false,
				'album_thumb_css_aspect_ratio' => 'aspect-square',
			],
		]);
	}

	public function testGetAsUserMayUpload1(): void
	{
		$response = $this->actingAs($this->userMayUpload1)->getJson('Albums');
		$this->assertOk($response);
		self::assertCount(8, $response->json('smart_albums'));
		$response->assertSee($this->album1->id);
		$response->assertSee($this->album4->id);
		$response->assertJson([
			'smart_albums' => [],
			'tag_albums' => [
				[
					'id' => $this->tagAlbum1->id,
					'title' => $this->tagAlbum1->title,
					'thumb' => [
						'id' => $this->photo1->id,
					],
				],
			],
			'albums' => [
				[
					'id' => $this->album1->id,
					'title' => $this->album1->title,
					'thumb' => [
						'id' => $this->photo1->id,
					],
					'is_nsfw' => false,
					'is_public' => false,
					'is_password_required' => false,
					'is_tag_album' => false,
					'has_subalbum' => true,
				],
			],
			'shared_albums' => [
				[
					'id' => $this->album4->id,
					'title' => $this->album4->title,
					'thumb' => [
						'id' => $this->photo4->id,
					],
					'is_nsfw' => false,
					'is_public' => true,
					'is_password_required' => false,
					'is_tag_album' => false,
					'has_subalbum' => true,
				],
			],
			'config' => [
				'is_search_accessible' => true,
				'album_thumb_css_aspect_ratio' => 'aspect-square',
			],
		]);
	}

	public function testGetAsUserMayUpload2(): void
	{
		$response = $this->actingAs($this->userMayUpload2)->getJson('Albums');
		$this->assertOk($response);
		$response->assertSee($this->album1->id);
		$response->assertSee($this->album2->id);
		$response->assertSee($this->album4->id);
		$response->assertJson([
			'smart_albums' => [],
			'tag_albums' => [],
			'albums' => [
				[
					'id' => $this->album2->id,
					'title' => $this->album2->title,
					'thumb' => [
						'id' => $this->photo2->id,
					],
					'is_nsfw' => false,
					'is_public' => false,
					'is_password_required' => false,
					'is_tag_album' => false,
					'has_subalbum' => true,
				],
			],
			'shared_albums' => [
				[
					'id' => $this->album1->id,
					'title' => $this->album1->title,
					'thumb' => [
						'id' => $this->photo1->id,
					],
					'is_nsfw' => false,
					'is_public' => false,
					'is_password_required' => false,
					'is_tag_album' => false,
					'has_subalbum' => true,
				],
				[
					'id' => $this->album4->id,
					'title' => $this->album4->title,
					'thumb' => [
						'id' => $this->photo4->id,
					],
					'is_nsfw' => false,
					'is_public' => true,
					'is_password_required' => false,
					'is_tag_album' => false,
					'has_subalbum' => true,
				],
			],
			'config' => [
				'is_search_accessible' => true,
				'album_thumb_css_aspect_ratio' => 'aspect-square',
			],
		]);
	}

	public function testPinnedAlbumsDeduplicationTrue(): void
	{
		Configs::set('deduplicate_pinned_albums', true);

		// Pin album1
		$this->actingAs($this->userMayUpload1)->patchJson('Album::setPinned', [
			'album_id' => $this->album1->id,
			'is_pinned' => true,
		]);

		// Get albums as the owner
		$response = $this->actingAs($this->userMayUpload1)->getJson('Albums');
		$this->assertOk($response);

		$pinnedAlbums = $response->json('pinned_albums');
		$albums = $response->json('albums');

		// Verify album1 is in pinned_albums
		$pinnedIds = array_column($pinnedAlbums, 'id');
		self::assertContains($this->album1->id, $pinnedIds, 'Album1 should be in pinned_albums');

		// Verify album1 is NOT in regular albums (deduplicated)
		$albumIds = array_column($albums, 'id');
		self::assertNotContains($this->album1->id, $albumIds, 'Album1 should NOT be in regular albums when pinned');

		Configs::set('deduplicate_pinned_albums', false);
	}

	public function testPinnedAlbumsDeduplicationFalse(): void
	{
		Configs::set('deduplicate_pinned_albums', false);

		// Pin album1
		$this->actingAs($this->userMayUpload1)->patchJson('Album::setPinned', [
			'album_id' => $this->album1->id,
			'is_pinned' => true,
		]);

		// Get albums as the owner
		$response = $this->actingAs($this->userMayUpload1)->getJson('Albums');
		$this->assertOk($response);

		$pinnedAlbums = $response->json('pinned_albums');
		$albums = $response->json('albums');

		// Verify album1 is in pinned_albums
		$pinnedIds = array_column($pinnedAlbums, 'id');
		self::assertContains($this->album1->id, $pinnedIds, 'Album1 should be in pinned_albums');

		// Verify album1 IS in regular albums (not deduplicated when config is false)
		$albumIds = array_column($albums, 'id');
		self::assertContains($this->album1->id, $albumIds, 'Album1 should be in regular albums even when pinned');

		Configs::set('deduplicate_pinned_albums', false);
	}

	public function testLockedAlbumHidesThumbByDefault(): void
	{
		$lockedAlbum = Album::factory()->as_root()->owned_by($this->userMayUpload1)->create();
		$photo = Photo::factory()->owned_by($this->userMayUpload1)->in($lockedAlbum)->create();
		AccessPermission::factory()->public()->visible()->locked()->for_album($lockedAlbum)->create();
		new RecomputeAlbumStatsJob($lockedAlbum->id)->handle();

		$response = $this->getJson('Albums');
		$this->assertOk($response);

		$albums = $response->json('albums');
		$found = null;
		foreach ($albums as $album) {
			if ($album['id'] === $lockedAlbum->id) {
				$found = $album;
				break;
			}
		}

		self::assertNotNull($found, 'locked album should still appear in the listing');
		self::assertTrue($found['is_password_required']);
		self::assertTrue($found['is_locked']);
		self::assertNull($found['thumb']);
	}

	public function testLockedAlbumShowsThumbWhenGlobalConfigEnabled(): void
	{
		Configs::set('show_cover_of_locked_albums', true);

		$lockedAlbum = Album::factory()->as_root()->owned_by($this->userMayUpload1)->create();
		$photo = Photo::factory()->owned_by($this->userMayUpload1)->in($lockedAlbum)->create();
		AccessPermission::factory()->public()->visible()->locked()->for_album($lockedAlbum)->create();
		new RecomputeAlbumStatsJob($lockedAlbum->id)->handle();

		$found = $this->findAlbumInListing($lockedAlbum->id);

		self::assertNotNull($found, 'locked album should still appear in the listing');
		self::assertTrue($found['is_password_required'], 'album must remain locked for browsing photos');
		self::assertTrue($found['is_locked'], 'the global cover config does not unlock the album itself');
		self::assertNotNull($found['thumb']);
		self::assertSame($photo->id, $found['thumb']['id']);
	}

	public function testLockedAlbumShowsSelectedCoverWhenGlobalConfigEnabled(): void
	{
		Configs::set('show_selected_cover_on_locked_albums', true);

		$lockedAlbum = Album::factory()->as_root()->owned_by($this->userMayUpload1)->create();
		Photo::factory()->owned_by($this->userMayUpload1)->in($lockedAlbum)->create();
		$selectedCover = Photo::factory()->owned_by($this->userMayUpload1)->in($lockedAlbum)->create();
		$lockedAlbum->cover_id = $selectedCover->id;
		$lockedAlbum->save();
		AccessPermission::factory()->public()->visible()->locked()->for_album($lockedAlbum)->create();
		new RecomputeAlbumStatsJob($lockedAlbum->id)->handle();

		$found = $this->findAlbumInListing($lockedAlbum->id);

		self::assertNotNull($found, 'locked album should still appear in the listing');
		self::assertTrue($found['is_locked']);
		self::assertNotNull($found['thumb']);
		self::assertSame($selectedCover->id, $found['thumb']['id']);
	}

	public function testLockedAlbumHidesAutoSelectedCoverEvenWhenSelectedCoverConfigEnabled(): void
	{
		Configs::set('show_selected_cover_on_locked_albums', true);

		$lockedAlbum = Album::factory()->as_root()->owned_by($this->userMayUpload1)->create();
		Photo::factory()->owned_by($this->userMayUpload1)->in($lockedAlbum)->create();
		AccessPermission::factory()->public()->visible()->locked()->for_album($lockedAlbum)->create();
		new RecomputeAlbumStatsJob($lockedAlbum->id)->handle();

		$found = $this->findAlbumInListing($lockedAlbum->id);

		self::assertNotNull($found, 'locked album should still appear in the listing');
		self::assertTrue($found['is_locked']);
		self::assertNull($found['thumb'], 'an auto-selected cover must not leak through the manual-cover-only setting');
	}

	public function testLockedAlbumShowsThumbToOwner(): void
	{
		$locked_album = Album::factory()->as_root()->owned_by($this->userMayUpload1)->create();
		$photo = Photo::factory()->owned_by($this->userMayUpload1)->in($locked_album)->create();
		AccessPermission::factory()->public()->visible()->locked()->for_album($locked_album)->create();
		new RecomputeAlbumStatsJob($locked_album->id)->handle();

		$this->actingAs($this->userMayUpload1);
		$found = $this->findAlbumInListing($locked_album->id);

		self::assertNotNull($found);
		self::assertTrue($found['is_password_required']);
		self::assertFalse($found['is_locked'], 'the owner needs no password');
		self::assertSame($photo->id, $found['thumb']['id']);
	}

	public function testLockedAlbumShowsThumbToAdmin(): void
	{
		$locked_album = Album::factory()->as_root()->owned_by($this->userMayUpload1)->create();
		$photo = Photo::factory()->owned_by($this->userMayUpload1)->in($locked_album)->create();
		AccessPermission::factory()->public()->visible()->locked()->for_album($locked_album)->create();
		new RecomputeAlbumStatsJob($locked_album->id)->handle();

		$this->actingAs($this->admin);
		$found = $this->findAlbumInListing($locked_album->id);

		self::assertNotNull($found);
		self::assertFalse($found['is_locked'], 'an admin needs no password');
		self::assertSame($photo->id, $found['thumb']['id']);
	}

	public function testLockedAlbumShowsThumbToSharedUser(): void
	{
		$locked_album = Album::factory()->as_root()->owned_by($this->userMayUpload1)->create();
		$photo = Photo::factory()->owned_by($this->userMayUpload1)->in($locked_album)->create();
		AccessPermission::factory()->public()->visible()->locked()->for_album($locked_album)->create();
		AccessPermission::factory()->for_user($this->userMayUpload2)->visible()->for_album($locked_album)->create();
		new RecomputeAlbumStatsJob($locked_album->id)->handle();

		$this->actingAs($this->userMayUpload2);
		$found = $this->findAlbumInListing($locked_album->id);

		self::assertNotNull($found);
		self::assertFalse($found['is_locked'], 'a direct share needs no password');
		self::assertSame($photo->id, $found['thumb']['id']);
	}

	public function testLockedAlbumHidesThumbFromOtherUser(): void
	{
		$locked_album = Album::factory()->as_root()->owned_by($this->userMayUpload1)->create();
		Photo::factory()->owned_by($this->userMayUpload1)->in($locked_album)->create();
		AccessPermission::factory()->public()->visible()->locked()->for_album($locked_album)->create();
		new RecomputeAlbumStatsJob($locked_album->id)->handle();

		$this->actingAs($this->userMayUpload2);
		$found = $this->findAlbumInListing($locked_album->id);

		self::assertNotNull($found);
		self::assertTrue($found['is_locked'], 'neither owner, admin nor shared: the password is needed');
		self::assertNull($found['thumb']);
	}

	/**
	 * @return array<string,mixed>|null
	 */
	private function findAlbumInListing(string $album_id): ?array
	{
		$response = $this->getJson('Albums');
		$this->assertOk($response);

		foreach ([...$response->json('albums'), ...$response->json('shared_albums')] as $album) {
			if ($album['id'] === $album_id) {
				return $album;
			}
		}

		return null;
	}
}