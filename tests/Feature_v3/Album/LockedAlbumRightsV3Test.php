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

use App\Jobs\RecomputeAlbumStatsJob;
use App\Models\AccessPermission;
use App\Models\Album;
use App\Models\Configs;
use App\Models\User;
use App\Policies\AlbumPolicy;
use Tests\Feature_v3\Base\BaseApiWithDataTest;

/**
 * The v3 `/rights` listings show the grants of a public, password-protected
 * album to whoever can access it, as {@see AlbumPolicy} allows them: once it
 * is unlocked, through a share, or to its owner. The password guards the
 * access only.
 *
 * The listings are cached: a grant shown after the unlock must not be hidden
 * by the entry cached before it.
 */
class LockedAlbumRightsV3Test extends BaseApiWithDataTest
{
	public function setUp(): void
	{
		parent::setUp();
		config(['features.enable-caching' => true]);
		Configs::set('managed_cache_enabled', '1');
		Configs::set('managed_cache_albums_enabled', '1');
	}

	public function tearDown(): void
	{
		Configs::set('managed_cache_enabled', '0');
		Configs::set('managed_cache_albums_enabled', '0');
		parent::tearDown();
	}

	private function lockedAlbum(?Album $parent = null, ?User $owner = null): Album
	{
		$factory = Album::factory()->owned_by($owner ?? User::factory()->create());
		$album = ($parent === null ? $factory->as_root() : $factory->children_of($parent))->create();
		AccessPermission::factory()->public()->visible()->locked()->grants_download()->for_album($album)->create();
		new RecomputeAlbumStatsJob($album->id, propagate_to_parent: false)->handle();

		return $album;
	}

	/**
	 * @param array<string,mixed> $json
	 */
	private function grantsDownload(array $json, string $album_id): bool
	{
		$idx = array_search($album_id, $json['ids'], true);
		self::assertNotFalse($idx, 'the locked album is listed');

		return $json['grants_download'][$idx];
	}

	public function testRootRightsShowDownloadOnlyOnceUnlocked(): void
	{
		$locked = $this->lockedAlbum();

		$json = $this->getJsonV3('Albums/root/rights?scope=shared')->assertOk()->json();
		self::assertFalse($this->grantsDownload($json, $locked->id));

		resolve(AlbumPolicy::class)->unlock($locked);

		$json = $this->getJsonV3('Albums/root/rights?scope=shared')->assertOk()->json();
		self::assertTrue($this->grantsDownload($json, $locked->id));
	}

	public function testChildrenRightsShowDownloadOnlyOnceUnlocked(): void
	{
		$locked = $this->lockedAlbum($this->album4);

		$json = $this->getJsonV3("Albums/{$this->album4->id}/rights")->assertOk()->json();
		self::assertFalse($this->grantsDownload($json, $locked->id));

		resolve(AlbumPolicy::class)->unlock($locked);

		$json = $this->getJsonV3("Albums/{$this->album4->id}/rights")->assertOk()->json();
		self::assertTrue($this->grantsDownload($json, $locked->id));
	}

	public function testUserWithoutShareSeesDownloadOnlyOnceUnlocked(): void
	{
		$locked = $this->lockedAlbum($this->album4);
		$this->actingAs($this->userNoUpload);

		$json = $this->getJsonV3("Albums/{$this->album4->id}/rights")->assertOk()->json();
		self::assertFalse($this->grantsDownload($json, $locked->id));

		resolve(AlbumPolicy::class)->unlock($locked);

		$json = $this->getJsonV3("Albums/{$this->album4->id}/rights")->assertOk()->json();
		self::assertTrue($this->grantsDownload($json, $locked->id));
	}

	public function testShareShowsPublicDownloadWithoutUnlocking(): void
	{
		$locked = $this->lockedAlbum($this->album4);
		AccessPermission::factory()->for_user($this->userNoUpload)->for_album($locked)->visible()->create();
		$this->actingAs($this->userNoUpload);

		$json = $this->getJsonV3("Albums/{$this->album4->id}/rights")->assertOk()->json();
		self::assertTrue($this->grantsDownload($json, $locked->id));
	}

	public function testOwnerShowsPublicDownloadWithoutUnlocking(): void
	{
		// A child album goes to the parent's owner: the owner's album is a root one.
		$owner = User::factory()->create();
		$locked = $this->lockedAlbum(null, $owner);
		$this->actingAs($owner);

		$json = $this->getJsonV3('Albums/root/rights?scope=own')->assertOk()->json();
		self::assertTrue($this->grantsDownload($json, $locked->id));
	}

	public function testTagRightsShowDownloadOnlyOnceUnlocked(): void
	{
		AccessPermission::factory()->public()->visible()->locked()->grants_download()->create(['base_album_id' => $this->tagAlbum1->id]);
		$this->actingAs($this->userNoUpload);

		$json = $this->getJsonV3('Albums/tags/rights')->assertOk()->json();
		self::assertFalse($this->grantsDownload($json, $this->tagAlbum1->id));

		resolve(AlbumPolicy::class)->unlock($this->tagAlbum1);

		$json = $this->getJsonV3('Albums/tags/rights')->assertOk()->json();
		self::assertTrue($this->grantsDownload($json, $this->tagAlbum1->id));
	}

	public function testOpenPublicAlbumShowsDownload(): void
	{
		$open = Album::factory()->children_of($this->album4)->owned_by(User::factory()->create())->create();
		AccessPermission::factory()->public()->visible()->grants_download()->for_album($open)->create();

		$json = $this->getJsonV3("Albums/{$this->album4->id}/rights")->assertOk()->json();
		self::assertTrue($this->grantsDownload($json, $open->id));
	}
}
