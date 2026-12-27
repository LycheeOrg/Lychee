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

namespace Tests\Feature_v2\Sitemap;

namespace Tests\Feature_v2\Sitemap;

use App\Actions\Album\SyncRecursiveNsfw;
use App\Actions\Sitemap\ListSitemapAlbums;
use App\Actions\Sitemap\ListSitemapPhotos;
use App\DTO\SitemapPhotoRow;
use App\Enum\SizeVariantType;
use App\Events\PhotoListingCacheFlushRequested;
use App\Events\PhotoSaved;
use App\Models\AccessPermission;
use App\Models\Album;
use App\Models\Configs;
use App\Models\Photo;
use App\Repositories\ConfigManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Tests\Feature_v2\Base\BaseApiWithDataTest;

/**
 * Feature 141: photos listed in the sitemap (FR-141-03 … FR-141-06, FR-141-08,
 * FR-141-10). Fixtures: `photo4` in `album4` and `subPhoto4` in its child
 * `subAlbum4` are public, without full photo access. Every other fixture photo
 * is private.
 */
class SitemapPhotosTest extends BaseApiWithDataTest
{
	/**
	 * S-141-02, S-141-03, S-141-07: photos of public albums in tree order,
	 * each with its own album. No private, unsorted or tagged photo.
	 */
	public function testPhotosOfListedAlbumsInTreeOrder(): void
	{
		AccessPermission::factory()->public()->visible()->create(['base_album_id' => $this->tagAlbum1->id]);

		$rows = $this->list();

		self::assertContainsOnlyInstancesOf(SitemapPhotoRow::class, $rows);
		self::assertSame([$this->photo4->id, $this->subPhoto4->id], array_column($rows, 'id'));
		self::assertSame([$this->album4->id, $this->subAlbum4->id], array_column($rows, 'album_key'));
	}

	/**
	 * S-141-03: photos of password-protected and link-only albums, and of
	 * public albums below them, are left out.
	 */
	public function testLockedAndLinkOnlyAlbums(): void
	{
		$locked = $this->root();
		AccessPermission::factory()->public()->visible()->locked()->for_album($locked)->create();
		$link_only = $this->root();
		AccessPermission::factory()->public()->for_album($link_only)->create();
		foreach ([$locked, $link_only] as $album) {
			$child = Album::factory()->children_of($album)->owned_by($this->admin)->create();
			AccessPermission::factory()->public()->visible()->for_album($child)->create();
			$this->photoIn($album);
			$this->photoIn($child);
		}

		self::assertSame([$this->photo4->id, $this->subPhoto4->id], array_column($this->list(), 'id'));
	}

	/**
	 * S-141-04.
	 */
	public function testRootOnly(): void
	{
		self::assertSame([$this->photo4->id], array_column($this->list(root_only: true), 'id'));
	}

	/**
	 * S-141-05.
	 */
	public function testSensitiveAlbums(): void
	{
		$sensitive = $this->publicAlbum();
		$photo = $this->photoIn($sensitive);
		$sensitive->is_nsfw = true;
		$sensitive->save();
		resolve(SyncRecursiveNsfw::class)->do();

		self::assertNotContains($photo->id, array_column($this->list(hide_nsfw: true), 'id'));
		self::assertContains($photo->id, array_column($this->list(hide_nsfw: false), 'id'));
	}

	/**
	 * S-141-06: a photo waiting in the trash is left out.
	 */
	public function testTrashedPhotoIsLeftOut(): void
	{
		DB::table('trashed_photos')->insert(['photo_id' => $this->photo4->id, 'trashed_at' => now()]);

		self::assertSame([$this->subPhoto4->id], array_column($this->list(), 'id'));
	}

	/**
	 * S-141-06: an upload that is not validated yet is left out.
	 */
	public function testUnvalidatedPhotoIsLeftOut(): void
	{
		DB::table('photos')->where('id', '=', $this->photo4->id)->update(['is_validated' => false]);

		self::assertSame([$this->subPhoto4->id], array_column($this->list(), 'id'));
	}

	/**
	 * S-141-06: a reject is left out only while rejects are hidden from guests.
	 */
	public function testRejectedPhoto(): void
	{
		DB::table('photo_album')->where('photo_id', '=', $this->photo4->id)->update(['cull_status' => -1]);

		$this->withConfigs(['culling_enabled' => '1', 'rejected_photos_visibility' => 'shown'], function (): void {
			self::assertContains($this->photo4->id, array_column($this->list(), 'id'));
		});
		$this->withConfigs(['culling_enabled' => '1', 'rejected_photos_visibility' => 'hidden_from_visitors'], function (): void {
			self::assertSame([$this->subPhoto4->id], array_column($this->list(), 'id'));
		});
	}

	/**
	 * S-141-08: a photo in two listed albums appears once, under the first in tree order.
	 */
	public function testPhotoInTwoAlbumsIsListedOnce(): void
	{
		$this->subPhoto4->albums()->attach($this->album4->id);

		$rows = $this->list();

		self::assertEqualsCanonicalizing([$this->photo4->id, $this->subPhoto4->id], array_column($rows, 'id'));
		self::assertSame([$this->album4->id, $this->album4->id], array_column($rows, 'album_key'));
	}

	/**
	 * S-141-08: a photo in a private and a listed album is listed under the latter.
	 */
	public function testPhotoAlsoInAPrivateAlbum(): void
	{
		$this->photo1->albums()->attach($this->subAlbum4->id);

		$rows = array_column($this->list(), 'album_key', 'id');

		self::assertSame($this->subAlbum4->id, $rows[$this->photo1->id]);
	}

	/**
	 * S-141-09.
	 */
	public function testAlbumSlugIsTheKey(): void
	{
		$this->album4->slug = 'public-album';
		$this->album4->save();

		self::assertSame('public-album', $this->list()[0]->album_key);
	}

	/**
	 * S-141-10: medium, else medium2x, else small.
	 */
	public function testImageVariantOrder(): void
	{
		$this->grantFullAccess($this->album4);

		foreach ([SizeVariantType::MEDIUM, SizeVariantType::MEDIUM2X, SizeVariantType::SMALL] as $type) {
			$row = $this->list(with_images: true)[0];
			self::assertSame($this->path($this->photo4, $type), $row->image_path);
			self::assertSame($type->value, $row->image_type);
			self::assertSame('images', $row->image_disk);
			DB::table('size_variants')->where('photo_id', '=', $this->photo4->id)->where('type', '=', $type->value)->delete();
		}

		// S-141-12: none left, the original is never used.
		$row = $this->list(with_images: true)[0];
		self::assertSame($this->photo4->id, $row->id);
		self::assertNull($row->image_path);
	}

	/**
	 * S-141-10: without the setting, no image is read.
	 */
	public function testNoImageUnlessAskedFor(): void
	{
		$this->grantFullAccess($this->album4);

		self::assertNull($this->list()[0]->image_path);
	}

	/**
	 * S-141-11: full access counts per album.
	 */
	public function testNoImageWithoutFullPhotoAccess(): void
	{
		$this->grantFullAccess($this->subAlbum4);

		$rows = $this->list(with_images: true);

		self::assertSame([$this->photo4->id, $this->subPhoto4->id], array_column($rows, 'id'));
		self::assertNull($rows[0]->image_path);
		self::assertNotNull($rows[1]->image_path);
	}

	/**
	 * S-141-11, ADR-141-01: a photo without a medium counts as not protected
	 * in Feature 121, but still needs full photo access here.
	 */
	public function testNoImageWithoutFullPhotoAccessNorMedium(): void
	{
		DB::table('size_variants')->where('photo_id', '=', $this->photo4->id)
			->whereIn('type', [SizeVariantType::MEDIUM->value, SizeVariantType::MEDIUM2X->value])->delete();

		self::assertNull($this->list(with_images: true)[0]->image_path);
	}

	/**
	 * S-141-11: a grant to one user is not a grant to guests.
	 */
	public function testUserGrantIsNotAGuestGrant(): void
	{
		AccessPermission::factory()->for_user($this->userMayUpload1)->for_album($this->album4)->visible()->grants_full_photo()->create();

		$rows = $this->list(with_images: true);

		self::assertCount(2, $rows);
		self::assertNull($rows[0]->image_path);
	}

	/**
	 * S-141-12.
	 */
	public function testVideoHasNoImage(): void
	{
		$this->grantFullAccess($this->album4);
		DB::table('photos')->where('id', '=', $this->photo4->id)->update(['mime_type' => 'video/mp4']);

		$row = $this->list(with_images: true)[0];

		self::assertSame($this->photo4->id, $row->id);
		self::assertNull($row->image_path);
	}

	/**
	 * S-141-15.
	 */
	public function testWatermarkedFile(): void
	{
		$this->grantFullAccess($this->album4);
		$this->grantFullAccess($this->subAlbum4);
		DB::table('size_variants')->where('photo_id', '=', $this->photo4->id)->where('type', '=', SizeVariantType::MEDIUM->value)
			->update(['short_path_watermarked' => 'medium/watermarked.jpg']);

		self::assertSame($this->path($this->photo4, SizeVariantType::MEDIUM), $this->list(with_images: true)[0]->image_path);

		$rows = $this->list(with_images: true, watermarked: true);
		self::assertSame('medium/watermarked.jpg', $rows[0]->image_path);
		self::assertSame($this->path($this->subPhoto4, SizeVariantType::MEDIUM), $rows[1]->image_path);
	}

	/**
	 * S-141-18: root, albums and photos share the cap.
	 */
	public function testCap(): void
	{
		Log::spy();
		$albums = resolve(ListSitemapAlbums::class)->do(false, true);
		self::assertCount(2, $albums);

		// Root, two albums and one photo.
		$rows = app()->make(ListSitemapPhotos::class, ['max_urls' => 4])->do($albums, false, true, false, false);

		self::assertSame([$this->photo4->id], array_column($rows, 'id'));
		Log::shouldHaveReceived('warning')->once();
	}

	public function testNoWarningAtTheCap(): void
	{
		Log::spy();
		$albums = resolve(ListSitemapAlbums::class)->do(false, true);

		$rows = app()->make(ListSitemapPhotos::class, ['max_urls' => 5])->do($albums, false, true, false, false);

		self::assertCount(2, $rows);
		Log::shouldNotHaveReceived('warning');
	}

	/**
	 * NFR-141-01: one query for all photos of up to 500 albums.
	 */
	public function testOneQuery(): void
	{
		$albums = resolve(ListSitemapAlbums::class)->do(false, true);
		$action = resolve(ListSitemapPhotos::class);
		DB::flushQueryLog();
		DB::enableQueryLog();

		$action->do($albums, false, true, true, false);

		$queries = array_filter(array_column(DB::getQueryLog(), 'query'), fn (string $q): bool => str_contains($q, 'photo_album'));
		DB::disableQueryLog();
		self::assertCount(1, $queries);
	}

	/**
	 * NFR-141-02, NFR-141-03, S-141-19: cached until a photo changes, one
	 * entry per combination of settings.
	 */
	public function testRowsAreCachedUntilAPhotoIsAdded(): void
	{
		config(['features.enable-caching' => true]);
		$this->grantFullAccess($this->album4);
		$before = $this->list();

		$photo = $this->photoIn($this->album4);
		self::assertEquals($before, $this->list(), 'expected the cached rows');
		self::assertNotNull($this->list(with_images: true)[0]->image_path, 'images need their own entry');

		PhotoSaved::dispatch([$photo->id]);
		self::assertContains($photo->id, array_column($this->list(), 'id'));
	}

	/**
	 * NFR-141-02: changing who sees rejects flushes the photo listings, and the photo rows with them.
	 */
	public function testRowsFollowTheVisibilityOfRejects(): void
	{
		config(['features.enable-caching' => true]);
		DB::table('photo_album')->where('photo_id', '=', $this->photo4->id)->update(['cull_status' => -1]);

		$this->withConfigs(['culling_enabled' => '1', 'rejected_photos_visibility' => 'shown'], function (): void {
			self::assertContains($this->photo4->id, array_column($this->list(), 'id'));
		});
		$this->withConfigs(['culling_enabled' => '1', 'rejected_photos_visibility' => 'hidden_from_visitors'], function (): void {
			PhotoListingCacheFlushRequested::dispatch();
			self::assertSame([$this->subPhoto4->id], array_column($this->list(), 'id'));
		});
	}

	/**
	 * NFR-141-02: rows cached for one set of albums are not served for another.
	 */
	public function testRowsBelongToTheirAlbums(): void
	{
		config(['features.enable-caching' => true]);
		$albums = resolve(ListSitemapAlbums::class)->do(false, true);
		$action = resolve(ListSitemapPhotos::class);

		self::assertCount(2, $action->do($albums, false, true, false, false));
		self::assertSame([$this->photo4->id], array_column($action->do([$albums[0]], false, true, false, false), 'id'));
	}

	/**
	 * @return list<SitemapPhotoRow>
	 */
	private function list(bool $root_only = false, bool $hide_nsfw = true, bool $with_images = false, bool $watermarked = false): array
	{
		$albums = resolve(ListSitemapAlbums::class)->do($root_only, $hide_nsfw);

		return resolve(ListSitemapPhotos::class)->do($albums, $root_only, $hide_nsfw, $with_images, $watermarked);
	}

	private function root(): Album
	{
		return Album::factory()->as_root()->owned_by($this->admin)->create();
	}

	private function publicAlbum(): Album
	{
		$album = $this->root();
		AccessPermission::factory()->public()->visible()->for_album($album)->create();

		return $album;
	}

	private function photoIn(Album $album): Photo
	{
		return Photo::factory()->owned_by($this->admin)->in($album)->create();
	}

	private function grantFullAccess(Album $album): void
	{
		DB::table('access_permissions')->where('base_album_id', '=', $album->id)
			->whereNull('user_id')->whereNull('user_group_id')
			->update(['grants_full_photo_access' => true]);
	}

	private function path(Photo $photo, SizeVariantType $type): string
	{
		return strval(DB::table('size_variants')->where('photo_id', '=', $photo->id)->where('type', '=', $type->value)->where('version', '=', 0)->value('short_path'));
	}

	/**
	 * Runs $run with the given settings, then puts the previous values back.
	 *
	 * @param array<string,string> $values
	 */
	private function withConfigs(array $values, \Closure $run): void
	{
		$initial = [];
		foreach (array_keys($values) as $key) {
			$initial[$key] = strval(Configs::query()->where('key', '=', $key)->value('value'));
		}

		try {
			foreach ($values as $key => $value) {
				Configs::set($key, $value);
			}
			$run();
		} finally {
			foreach ($initial as $key => $value) {
				Configs::query()->where('key', '=', $key)->update(['value' => $value]);
			}
			resolve(ConfigManager::class)->invalidateCache();
		}
	}
}
