<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2027 LycheeOrg.
 */

/**
 * @noinspection PhpDocMissingThrowsInspection
 * @noinspection PhpUnhandledExceptionInspection
 */

namespace Tests\Feature_v3\Frame;

use App\DTO\PhotoSortingCriterion;
use App\Enum\ColumnSortingType;
use App\Enum\OrderSortingType;
use App\Models\Album;
use App\Models\Configs;
use App\Models\Photo;
use App\Models\PhotoRating;
use App\Models\Tag;
use App\Models\TagAlbum;
use App\Repositories\ConfigManager;
use Tests\Feature_v3\Base\BaseApiWithDataTest;

/**
 * A random pick from an album whose photo query is already sorted (tag albums,
 * My rated pictures) is random, not the first photo of that sorting.
 *
 * Six photos drawn ten times: all draws identical has a probability of about 1e-7.
 */
class FrameRandomOrderTest extends BaseApiWithDataTest
{
	private const KEYS = [
		'mod_frame_enabled',
		'enable_my_rated_pictures',
		'SA_random_thumbs',
	];

	private const DRAWS = 10;

	/** @var array<string,string> */
	private array $initial_values = [];

	private TagAlbum $tag_album;

	/** @var array<int,string> */
	private array $tagged_ids = [];

	protected function setUp(): void
	{
		parent::setUp();
		foreach (self::KEYS as $key) {
			$this->initial_values[$key] = strval(Configs::query()->where('key', '=', $key)->value('value'));
		}
		Configs::set('mod_frame_enabled', '1');

		// Six tagged photos with distinct dates, so that a sorted query always has the same first photo.
		$tag = Tag::factory()->with_name('frame-random')->create();
		$album = Album::factory()->as_root()->owned_by($this->userMayUpload1)->create();
		foreach (range(1, 6) as $i) {
			$photo = Photo::factory()->owned_by($this->userMayUpload1)->with_title('Tagged ' . $i)->with_tags([$tag])->in($album)
				->state(['taken_at' => now()->subDays($i), 'created_at' => now()->subDays($i)])
				->create();
			$this->tagged_ids[] = $photo->id;
		}
		Photo::factory()->owned_by($this->userMayUpload1)->with_title('Untagged')->in($album)->create();

		$this->tag_album = TagAlbum::factory()->owned_by($this->userMayUpload1)->of_tags([$tag])->create();
		$this->tag_album->photo_sorting = new PhotoSortingCriterion(ColumnSortingType::TAKEN_AT, OrderSortingType::ASC);
		$this->tag_album->save();
	}

	protected function tearDown(): void
	{
		foreach ($this->initial_values as $key => $value) {
			Configs::query()->where('key', '=', $key)->update(['value' => $value]);
		}
		resolve(ConfigManager::class)->invalidateCache();
		parent::tearDown();
	}

	public function testTagAlbumFrameKeepsTheRandomOrder(): void
	{
		$titles = [];
		foreach (range(1, self::DRAWS) as $_) {
			$response = $this->actingAs($this->userMayUpload1)->getJsonWithData('Frame', ['album_id' => $this->tag_album->id]);
			$this->assertOk($response);
			$titles[] = $response->json('photo.title');
		}

		self::assertGreaterThan(1, count(array_unique($titles)));
		foreach ($titles as $title) {
			self::assertStringStartsWith('Tagged ', $title);
		}
	}

	public function testTagAlbumRandomPhotoKeepsTheRandomOrder(): void
	{
		$ids = [];
		foreach (range(1, self::DRAWS) as $_) {
			$response = $this->actingAs($this->userMayUpload1)->getJsonWithData('Photo::random', ['album_id' => $this->tag_album->id]);
			$this->assertOk($response);
			$ids[] = $response->json('id');
		}

		self::assertGreaterThan(1, count(array_unique($ids)));
		self::assertSame([], array_values(array_diff($ids, $this->tagged_ids)));
	}

	public function testMyRatedPicturesRandomPhotoKeepsTheRandomOrder(): void
	{
		Configs::set('enable_my_rated_pictures', '1');
		$this->rateTaggedPhotos();

		$ids = [];
		foreach (range(1, self::DRAWS) as $_) {
			$response = $this->actingAs($this->userMayUpload1)->getJsonWithData('Photo::random', ['album_id' => 'my_rated_pictures']);
			$this->assertOk($response);
			$ids[] = $response->json('id');
		}

		self::assertGreaterThan(1, count(array_unique($ids)));
		self::assertSame([], array_values(array_diff($ids, $this->tagged_ids)));
	}

	public function testMyRatedPicturesRandomThumbKeepsTheRandomOrder(): void
	{
		Configs::set('enable_my_rated_pictures', '1');
		Configs::set('SA_random_thumbs', '1');
		$this->rateTaggedPhotos();

		$ids = [];
		foreach (range(1, self::DRAWS) as $_) {
			$response = $this->actingAs($this->userMayUpload1)->getJson('Albums');
			$this->assertOk($response);
			$ids[] = collect($response->json('smart_albums'))->firstWhere('id', 'my_rated_pictures')['thumb']['id'];
		}

		self::assertGreaterThan(1, count(array_unique($ids)));
		self::assertSame([], array_values(array_diff($ids, $this->tagged_ids)));
	}

	/**
	 * Distinct ratings, so that the album's rating order always has the same first photo.
	 */
	private function rateTaggedPhotos(): void
	{
		foreach ($this->tagged_ids as $index => $photo_id) {
			PhotoRating::create([
				'photo_id' => $photo_id,
				'user_id' => $this->userMayUpload1->id,
				'rating' => 5 - min($index, 4),
			]);
		}
	}
}
