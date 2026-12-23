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

namespace Tests\Feature_v3\Photo;

use App\Enum\SizeVariantType;
use App\Enum\StorageDiskType;
use App\Models\Album;
use App\Models\Photo;
use App\Models\SizeVariant;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Feature_v3\Base\BaseApiWithDataTest;

/**
 * Feature 134 (FR-134-06, S-134-20): a photo with an older version is listed
 * once, with the size variants of its current version only.
 */
class PhotoVersionReadsTest extends BaseApiWithDataTest
{
	private const TITLE = 'versionedphotoreads';
	private const CURRENT_PLACEHOLDER = 'Y3VycmVudA==';
	private const OLDER_PLACEHOLDER = 'b2xkZXI=';

	private Album $album;
	private Photo $photo;

	/** @var string[] */
	private array $older_paths = [];

	protected function setUp(): void
	{
		parent::setUp();
		$this->album = Album::factory()->as_root()->owned_by($this->userMayUpload1)->create();
		$this->photo = Photo::factory()->owned_by($this->userMayUpload1)->in($this->album)->create(['title' => self::TITLE]);
		SizeVariant::factory()->for_photo($this->photo)->type(SizeVariantType::PLACEHOLDER)->create(['short_path' => self::CURRENT_PLACEHOLDER]);

		// A complete older version, with another ratio, under other paths.
		foreach ([SizeVariantType::ORIGINAL, SizeVariantType::MEDIUM2X, SizeVariantType::MEDIUM, SizeVariantType::SMALL2X, SizeVariantType::SMALL, SizeVariantType::THUMB2X, SizeVariantType::THUMB] as $type) {
			$older = SizeVariant::factory()->for_photo($this->photo)->type($type)->version(1)->create(['ratio' => 3.0]);
			$this->older_paths[] = $older->short_path;
		}
		SizeVariant::factory()->for_photo($this->photo)->type(SizeVariantType::PLACEHOLDER)->version(1)->create(['short_path' => self::OLDER_PLACEHOLDER]);
	}

	public function testRatiosListThePhotoOnceWithTheCurrentRatio(): void
	{
		$response = $this->actingAs($this->userMayUpload1)->getJsonV3("Albums/{$this->album->id}/Photos");
		$this->assertOk($response);

		self::assertSame([$this->photo->id], $response->json('ids'));
		self::assertSame([1.5], $response->json('ratios'));
	}

	public function testDetailsCarryTheCurrentVariantsOnly(): void
	{
		$response = $this->actingAs($this->userMayUpload1)->getJsonV3("Albums/{$this->album->id}/Photos/details", ['photo_ids' => [$this->photo->id]]);
		$this->assertOk($response);

		$this->assertNoOlderPath($this->contentOf($response));
		self::assertStringContainsString($this->currentPath(SizeVariantType::MEDIUM), $this->contentOf($response));
	}

	public function testTileUrlsUseTheCurrentVariants(): void
	{
		$response = $this->actingAs($this->userMayUpload1)->getJsonV3("Albums/{$this->album->id}/Photos/urls", ['photo_ids' => [$this->photo->id]]);
		$this->assertOk($response);

		self::assertSame([Storage::disk(StorageDiskType::LOCAL->value)->url($this->currentPath(SizeVariantType::THUMB))], $response->json('thumb_urls'));
		$this->assertNoOlderPath($this->contentOf($response));
	}

	public function testPlaceholdersUseTheCurrentVariant(): void
	{
		$response = $this->actingAs($this->userMayUpload1)->getJsonV3("Albums/{$this->album->id}/Photos/placeholders");
		$this->assertOk($response);

		self::assertSame([$this->photo->id], $response->json('ids'));
		self::assertSame([self::CURRENT_PLACEHOLDER], $response->json('placeholders'));
	}

	public function testSearchListsThePhotoOnce(): void
	{
		$response = $this->actingAs($this->userMayUpload1)->getJsonV3('Search/Photos', ['terms' => base64_encode(self::TITLE)]);
		$this->assertOk($response);

		self::assertSame([$this->photo->id], $response->json('ids'));
		self::assertSame([1.5], $response->json('ratios'));
	}

	public function testV2AlbumPhotosCarryTheCurrentVariantsOnly(): void
	{
		$response = $this->actingAs($this->userMayUpload1)->getJsonWithData('Album::photos', ['album_id' => $this->album->id]);
		$this->assertOk($response);

		self::assertCount(1, $response->json('photos'));
		$this->assertNoOlderPath($this->contentOf($response));
	}

	/**
	 * The response with unescaped slashes, so paths can be searched in it.
	 */
	private function contentOf(TestResponse $response): string
	{
		return \Safe\json_encode($response->json(), JSON_UNESCAPED_SLASHES);
	}

	private function currentPath(SizeVariantType $type): string
	{
		return SizeVariant::query()->where('photo_id', '=', $this->photo->id)->where('type', '=', $type)->firstOrFail()->short_path;
	}

	private function assertNoOlderPath(string $content): void
	{
		foreach ($this->older_paths as $path) {
			self::assertStringNotContainsString($path, $content);
		}
		self::assertStringNotContainsString(self::OLDER_PLACEHOLDER, $content);
	}
}
