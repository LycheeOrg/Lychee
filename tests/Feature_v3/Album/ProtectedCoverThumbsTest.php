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

use App\Models\AccessPermission;
use App\Models\Configs;
use Illuminate\Support\Facades\DB;
use Tests\Feature_v3\Base\BaseApiWithDataTest;

/**
 * Album cover thumbs of protected photos (Feature 121, FR-121-08 C2, S-121-15).
 *
 * `album4` (public through `perm4`) shows `photo4`; `subAlbum4` (public
 * through `perm44`) shows `subPhoto4`. With the grants off, a guest has no
 * full-photo access, so both covers are protected for them.
 */
class ProtectedCoverThumbsTest extends BaseApiWithDataTest
{
	protected function setUp(): void
	{
		parent::setUp();
		Configs::set('grants_full_photo_access', '1');
		Configs::set('secure_image_link_enabled', '0');
		Configs::set('temporary_image_link_enabled', '0');
		$this->album4->cover_id = $this->photo4->id;
		$this->album4->save();
		$this->subAlbum4->cover_id = $this->subPhoto4->id;
		$this->subAlbum4->save();
		$this->setGrants(false);
	}

	public function testRootListHidesTheCoverPath(): void
	{
		$this->assertHidden($this->rootThumbOfAlbum4());
	}

	public function testRootListKeepsStaticCoverWithFullPhotoAccess(): void
	{
		$this->setGrants(true);

		$this->assertStatic($this->rootThumbOfAlbum4());
	}

	public function testOwnerKeepsStaticCover(): void
	{
		$this->actingAs($this->userLocked);

		$this->assertStatic($this->rootThumbOfAlbum4());
	}

	public function testChildrenListHidesTheCoverPath(): void
	{
		$response = $this->getJsonWithData('Album::albums', ['album_id' => $this->album4->id]);
		$this->assertOk($response);
		$album = collect($response->json('data'))->firstWhere('id', $this->subAlbum4->id);
		self::assertIsArray($album, 'subAlbum4 is listed');

		$this->assertHidden($album['thumb']);
	}

	public function testTargetListHidesTheCoverPath(): void
	{
		// userMayUpload1 may edit album4 (so it is a move target) without full-photo access.
		AccessPermission::factory()->for_user($this->userMayUpload1)->for_album($this->album4)->visible()->grants_edit()->create(['grants_full_photo_access' => false]);

		$response = $this->actingAs($this->userMayUpload1)->getJson('Album::getTargetListAlbums?album_ids[]=' . $this->album1->id);
		$this->assertOk($response);
		$target = collect($response->json())->firstWhere('id', $this->album4->id);
		self::assertIsArray($target, 'album4 is a target');

		self::assertStringContainsString('/image/', $target['thumb']);
		self::assertStringNotContainsString('/uploads/', $target['thumb']);
	}

	public function testTargetListKeepsStaticCoverWithFullPhotoAccess(): void
	{
		AccessPermission::factory()->for_user($this->userMayUpload1)->for_album($this->album4)->visible()->grants_edit()->create(['grants_full_photo_access' => true]);

		$response = $this->actingAs($this->userMayUpload1)->getJson('Album::getTargetListAlbums?album_ids[]=' . $this->album1->id);
		$this->assertOk($response);
		$target = collect($response->json())->firstWhere('id', $this->album4->id);
		self::assertIsArray($target, 'album4 is a target');

		self::assertStringContainsString('/uploads/', $target['thumb']);
	}

	public function testOneGrantsQueryPerResponse(): void
	{
		DB::flushQueryLog();
		DB::enableQueryLog();
		$this->getJson('Albums')->assertOk();
		$log = DB::getQueryLog();
		DB::disableQueryLog();

		$grants = array_filter(
			array_map(fn (array $q): string => str_replace(['"', '`'], '', $q['query']), $log),
			fn (string $sql): bool => str_contains($sql, 'as grants_full_photo_access') && str_contains($sql, 'group by photo_album.photo_id'),
		);

		self::assertCount(1, $grants);
	}

	private function setGrants(bool $granted): void
	{
		foreach ([$this->perm4, $this->perm44] as $perm) {
			$perm->grants_full_photo_access = $granted;
			$perm->save();
		}
	}

	/**
	 * @return array<string,mixed>
	 */
	private function rootThumbOfAlbum4(): array
	{
		$response = $this->getJson('Albums');
		$this->assertOk($response);
		$album = collect($response->json('albums'))->firstWhere('id', $this->album4->id);
		self::assertIsArray($album, 'album4 is listed');
		self::assertIsArray($album['thumb'], 'album4 has a cover');

		return $album['thumb'];
	}

	/**
	 * @param array<string,mixed> $thumb
	 */
	private function assertHidden(array $thumb): void
	{
		foreach (['thumb', 'thumb2x'] as $key) {
			self::assertIsString($thumb[$key], "{$key} is sent");
			self::assertStringContainsString('/image/', $thumb[$key], "{$key} goes through /image");
			self::assertStringNotContainsString('/uploads/', $thumb[$key], "{$key} shows no path");
		}
	}

	/**
	 * @param array<string,mixed> $thumb
	 */
	private function assertStatic(array $thumb): void
	{
		foreach (['thumb', 'thumb2x'] as $key) {
			self::assertStringContainsString('/uploads/', (string) $thumb[$key], "{$key} keeps its static URL");
		}
	}
}
