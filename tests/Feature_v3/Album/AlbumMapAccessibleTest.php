<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

/**
 * @noinspection PhpDocMissingThrowsInspection
 * @noinspection PhpUnhandledExceptionInspection
 */

namespace Tests\Feature_v3\Album;

use App\Models\Album;
use App\Models\Configs;
use App\Models\Photo;
use App\Repositories\ConfigManager;
use Tests\Feature_v3\Base\BaseApiWithDataTest;

/**
 * `config.is_map_accessible` of `Album::head` tells whether the album has
 * a map to open: the map is enabled for the viewer and the album holds a
 * geotagged photo in the map's scope. The album photo tiles do not carry
 * coordinates, so the album action bar relies on this flag alone.
 */
class AlbumMapAccessibleTest extends BaseApiWithDataTest
{
	private const KEYS = [
		'map_display',
		'map_display_public',
		'map_include_subalbums',
	];

	/** @var array<string,string> */
	private array $initial_values = [];

	protected function setUp(): void
	{
		parent::setUp();
		foreach (self::KEYS as $key) {
			$this->initial_values[$key] = strval(Configs::query()->where('key', '=', $key)->value('value'));
		}
		Configs::set('map_display', '1');
		Configs::set('map_display_public', '1');
		Configs::set('map_include_subalbums', '0');
	}

	protected function tearDown(): void
	{
		foreach ($this->initial_values as $key => $value) {
			Configs::query()->where('key', '=', $key)->update(['value' => $value]);
		}
		resolve(ConfigManager::class)->invalidateCache();
		parent::tearDown();
	}

	private function isMapAccessible(string $album_id): mixed
	{
		$response = $this->getJsonWithData('Album::head', ['album_id' => $album_id]);
		$this->assertOk($response);

		return $response->json('config.is_map_accessible');
	}

	public function testGeotaggedAlbumHasMap(): void
	{
		self::assertTrue($this->actingAs($this->userMayUpload1)->isMapAccessible($this->album1->id));
	}

	public function testAlbumWithoutGeotaggedPhotoHasNoMap(): void
	{
		$album = Album::factory()->as_root()->owned_by($this->userMayUpload1)->create();
		Photo::factory()->owned_by($this->userMayUpload1)->in($album)->create();

		self::assertFalse($this->actingAs($this->userMayUpload1)->isMapAccessible($album->id));
	}

	public function testEmptyAlbumHasNoMap(): void
	{
		$album = Album::factory()->as_root()->owned_by($this->userMayUpload1)->create();

		self::assertFalse($this->actingAs($this->userMayUpload1)->isMapAccessible($album->id));
	}

	public function testSubAlbumPhotosCountOnlyWhenIncluded(): void
	{
		$album = Album::factory()->as_root()->owned_by($this->userMayUpload1)->create();
		Photo::factory()->owned_by($this->userMayUpload1)->in($album)->create();
		$sub_album = Album::factory()->children_of($album)->owned_by($this->userMayUpload1)->create();
		Photo::factory()->owned_by($this->userMayUpload1)->with_GPS_coordinates()->in($sub_album)->create();

		self::assertFalse($this->actingAs($this->userMayUpload1)->isMapAccessible($album->id));

		Configs::set('map_include_subalbums', '1');

		self::assertTrue($this->actingAs($this->userMayUpload1)->isMapAccessible($album->id));
	}

	public function testGeotaggedAlbumHasNoMapWhenMapDisabled(): void
	{
		Configs::set('map_display', '0');

		self::assertFalse($this->actingAs($this->userMayUpload1)->isMapAccessible($this->album1->id));
	}

	public function testGuestFollowsPublicMapSetting(): void
	{
		self::assertTrue($this->isMapAccessible($this->album4->id));

		Configs::set('map_display_public', '0');

		self::assertFalse($this->isMapAccessible($this->album4->id));
	}
}
