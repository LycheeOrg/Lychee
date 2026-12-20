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
use App\Models\Configs;
use App\Models\SizeVariant;
use Tests\Feature_v3\Base\BaseApiWithDataTest;

/**
 * Size variant URLs of a protected photo (Feature 121, FR-121-04, FR-121-08 C1;
 * S-121-10..12, S-121-15, S-121-21).
 *
 * `subPhoto4` sits in `subAlbum4`, public through `perm44`. With the grant
 * off, a guest has no full-photo access, so the photo is protected for them.
 */
class ProtectedPhotoUrlsTest extends BaseApiWithDataTest
{
	private const DERIVED = ['medium2x', 'medium', 'small2x', 'small', 'thumb2x', 'thumb'];

	protected function setUp(): void
	{
		parent::setUp();
		Configs::set('grants_full_photo_access', '1');
		Configs::set('secure_image_link_enabled', '0');
		Configs::set('temporary_image_link_enabled', '0');
		$this->setAlbumGrant(false);
	}

	protected function tearDown(): void
	{
		Configs::set('watermark_enabled', '0');
		Configs::set('watermark_public', '0');
		Configs::set('is_embed_enabled', '0');
		Configs::set('flow_public', '0');
		parent::tearDown();
	}

	public function testV2AlbumPhotosHideEveryPath(): void
	{
		$this->assertHidden($this->v2SizeVariants());
	}

	public function testV3DetailsHideEveryPath(): void
	{
		$response = $this->getJsonV3("Albums/{$this->subAlbum4->id}/Photos/details", ['photo_ids' => [$this->subPhoto4->id]]);
		$this->assertOk($response);
		$index = array_search($this->subPhoto4->id, $response->json('ids'), true);
		self::assertIsInt($index);

		$this->assertHidden($response->json("size_variants.{$index}"));
	}

	public function testEmbedHidesEveryPath(): void
	{
		Configs::set('is_embed_enabled', '1');

		$response = $this->getJson('Embed/' . $this->subAlbum4->id);
		$this->assertOk($response);
		$photo = collect($response->json('photos'))->firstWhere('id', $this->subPhoto4->id);
		self::assertIsArray($photo);

		$this->assertHidden($photo['size_variants']);
	}

	public function testFlowCoversHideEveryPath(): void
	{
		Configs::set('flow_public', '1');
		$this->perm4->grants_full_photo_access = false;
		$this->perm4->save();
		$this->album4->cover_id = $this->photo4->id;
		$this->album4->save();

		$response = $this->getJson('Flow');
		$this->assertOk($response);
		$item = collect($response->json('albums'))->firstWhere('id', $this->album4->id);
		self::assertIsArray($item, 'album4 is in the flow');

		$this->assertHidden($item['cover']);
	}

	public function testTheHiddenUrlIsServed(): void
	{
		$url = $this->v2SizeVariants()['medium']['url'];
		self::assertStringContainsString('/image/', $url);

		$response = $this->get($url);

		// The fixture has no file: reaching the file check means the URL was accepted.
		$this->assertNotFound($response);
		$response->assertSeeText('File not found');
	}

	public function testFullPhotoAccessKeepsStaticUrls(): void
	{
		$this->setAlbumGrant(true);

		$this->assertStatic($this->v2SizeVariants());
	}

	public function testVideoKeepsStaticUrls(): void
	{
		$this->subPhoto4->mime_type = 'video/mp4';
		$this->subPhoto4->save();

		$this->assertStatic($this->v2SizeVariants());
	}

	public function testPhotoWithoutMediumKeepsStaticUrls(): void
	{
		$this->subPhoto4->size_variants()->whereIn('type', [SizeVariantType::MEDIUM, SizeVariantType::MEDIUM2X])->delete();

		$this->assertStatic($this->v2SizeVariants());
	}

	public function testWatermarkWithItsOwnRandomPathKeepsItsStaticUrl(): void
	{
		$medium = $this->watermarkMedium('medium/ef/01/fedcba9876543210fedcba987654_wm.jpeg');

		$url = $this->v2SizeVariants()['medium']['url'];

		self::assertStringContainsString('/uploads/' . $medium->short_path_watermarked, $url);
	}

	public function testWatermarkSharingTheStemIsHidden(): void
	{
		$medium = SizeVariant::query()->where('photo_id', $this->subPhoto4->id)->where('type', SizeVariantType::MEDIUM)->firstOrFail();
		$this->watermarkMedium(str_replace('.jpg', '_wm.jpeg', $medium->short_path));

		$url = $this->v2SizeVariants()['medium']['url'];

		self::assertStringContainsString('/image/', $url);
		self::assertStringNotContainsString('/uploads/', $url);
	}

	private function watermarkMedium(string $watermarked_path): SizeVariant
	{
		Configs::set('watermark_enabled', '1');
		Configs::set('watermark_public', '1');
		$medium = SizeVariant::query()->where('photo_id', $this->subPhoto4->id)->where('type', SizeVariantType::MEDIUM)->firstOrFail();
		$medium->short_path_watermarked = $watermarked_path;
		$medium->save();

		return $medium;
	}

	private function setAlbumGrant(bool $granted): void
	{
		$this->perm44->grants_full_photo_access = $granted;
		$this->perm44->save();
	}

	/**
	 * @return array<string,mixed>
	 */
	private function v2SizeVariants(): array
	{
		$response = $this->getJsonWithData('Album::photos', ['album_id' => $this->subAlbum4->id]);
		$this->assertOk($response);
		$photo = collect($response->json('photos'))->firstWhere('id', $this->subPhoto4->id);
		self::assertIsArray($photo);

		return $photo['size_variants'];
	}

	/**
	 * @param array<string,mixed> $size_variants
	 */
	private function assertHidden(array $size_variants): void
	{
		self::assertNull($size_variants['original']['url'] ?? null, 'no original for a protected photo');
		foreach (self::DERIVED as $type) {
			$url = $size_variants[$type]['url'] ?? null;
			self::assertIsString($url, "{$type} is sent");
			self::assertStringContainsString('/image/', $url, "{$type} goes through /image");
			self::assertStringNotContainsString('/uploads/', $url, "{$type} shows no path");
		}
	}

	/**
	 * @param array<string,mixed> $size_variants
	 */
	private function assertStatic(array $size_variants): void
	{
		foreach ([...self::DERIVED, 'original'] as $type) {
			$url = $size_variants[$type]['url'] ?? null;
			if ($url !== null) {
				self::assertStringContainsString('/uploads/', $url, "{$type} keeps its static URL");
			}
		}
	}
}
