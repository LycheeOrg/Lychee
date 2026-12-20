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

namespace Tests\ImageProcessing\Album;

use App\Enum\DownloadVariantType;
use App\Enum\SizeVariantType;
use App\Models\AccessPermission;
use App\Models\Album;
use App\Models\Configs;
use App\Models\Photo;
use App\Models\SizeVariant;
use Illuminate\Support\Facades\Auth;
use function Safe\filesize;
use Tests\Constants\TestConstants;
use Tests\Feature_v2\Base\BaseApiWithDataTest;

/**
 * With `download_follows_full_photo_access` on, a user without full photo
 * access downloads no more than the photo view shows: the largest medium size.
 */
class DownloadFollowsFullPhotoAccessTest extends BaseApiWithDataTest
{
	public function tearDown(): void
	{
		Configs::set('download_follows_full_photo_access', false);
		Configs::set('raw_download_enabled', false);
		Configs::set('size_variant_format', 'original');
		parent::tearDown();
	}

	/**
	 * Uploads a photo as admin into the album and returns it with its size variants.
	 */
	private function uploadPhoto(string $filename, Album $album, string $title): Photo
	{
		$this->catchFailureSilence = [];
		$response = $this->actingAs($this->admin)->upload('Photo', filename: $filename, album_id: $album->id, file_name: $title);
		$this->assertCreated($response);

		$response = $this->getJsonWithData('Album::photos', ['album_id' => $album->id]);
		$this->assertOk($response);
		$photo_id = array_column($response->json('photos'), 'id', 'title')[$title] ?? null;
		self::assertNotNull($photo_id, 'The uploaded photo must be in the album.');

		return Photo::query()->with('size_variants')->findOrFail($photo_id);
	}

	/**
	 * Shares the album publicly with downloads, with or without full photo access.
	 */
	private function sharePublicly(Album $album, bool $grants_full_photo_access): void
	{
		$factory = AccessPermission::factory()->public()->visible()->grants_download()->for_album($album);
		if ($grants_full_photo_access) {
			$factory = $factory->grants_full_photo();
		}
		$factory->create();
	}

	private function largestMedium(Photo $photo): SizeVariant
	{
		$medium = $photo->size_variants->getSizeVariant(SizeVariantType::MEDIUM2X) ?? $photo->size_variants->getSizeVariant(SizeVariantType::MEDIUM);
		self::assertNotNull($medium, 'The sample must have a medium size.');

		return $medium;
	}

	public function testSettingOffServesTheOriginal(): void
	{
		$photo = $this->uploadPhoto(TestConstants::SAMPLE_FILE_NIGHT_IMAGE, $this->album5, 'night.jpg');
		$this->sharePublicly($this->album5, grants_full_photo_access: false);
		Auth::logout();

		$download = $this->download(photo_ids: [$photo->id], from_id: $this->album5->id, kind: DownloadVariantType::ORIGINAL);

		$download->assertHeader('Content-Length', filesize(base_path(TestConstants::SAMPLE_FILE_NIGHT_IMAGE)));
	}

	public function testSinglePhotoOriginalIsCapped(): void
	{
		Configs::set('download_follows_full_photo_access', true);
		$photo = $this->uploadPhoto(TestConstants::SAMPLE_FILE_NIGHT_IMAGE, $this->album5, 'night.jpg');
		$medium = $this->largestMedium($photo);
		$this->sharePublicly($this->album5, grants_full_photo_access: false);
		Auth::logout();

		$download = $this->download(photo_ids: [$photo->id], from_id: $this->album5->id, kind: DownloadVariantType::ORIGINAL);

		$download->assertHeader('Content-Length', $medium->filesize);
		self::assertStringContainsString('night-' . $medium->width . 'x' . $medium->height . '.jpg', $download->headers->get('Content-Disposition') ?? '');
	}

	public function testRawIsCapped(): void
	{
		Configs::set('download_follows_full_photo_access', true);
		Configs::set('raw_download_enabled', true);
		$photo = $this->uploadPhoto(TestConstants::SAMPLE_FILE_NIGHT_IMAGE, $this->album5, 'night.jpg');
		$medium = $this->largestMedium($photo);
		$this->sharePublicly($this->album5, grants_full_photo_access: false);
		Auth::logout();

		$download = $this->download(photo_ids: [$photo->id], from_id: $this->album5->id, kind: DownloadVariantType::RAW);

		$download->assertHeader('Content-Length', $medium->filesize);
	}

	public function testRequestedMediumIsServed(): void
	{
		Configs::set('download_follows_full_photo_access', true);
		$photo = $this->uploadPhoto(TestConstants::SAMPLE_FILE_NIGHT_IMAGE, $this->album5, 'night.jpg');
		$medium = $photo->size_variants->getSizeVariant(SizeVariantType::MEDIUM);
		self::assertNotNull($medium);
		$this->sharePublicly($this->album5, grants_full_photo_access: false);
		Auth::logout();

		$download = $this->download(photo_ids: [$photo->id], from_id: $this->album5->id, kind: DownloadVariantType::MEDIUM);

		$download->assertHeader('Content-Length', $medium->filesize);
	}

	public function testPhotoWithoutMediumServesTheOriginal(): void
	{
		Configs::set('download_follows_full_photo_access', true);
		$photo = $this->uploadPhoto(TestConstants::SAMPLE_FILE_MONGOLIA_IMAGE, $this->album5, 'mongolia.jpeg');
		self::assertFalse($photo->size_variants->hasMedium(), 'The sample must be smaller than the medium size.');
		$this->sharePublicly($this->album5, grants_full_photo_access: false);
		Auth::logout();

		$download = $this->download(photo_ids: [$photo->id], from_id: $this->album5->id, kind: DownloadVariantType::ORIGINAL);

		$download->assertHeader('Content-Length', filesize(base_path(TestConstants::SAMPLE_FILE_MONGOLIA_IMAGE)));
	}

	public function testRawOfPhotoWithoutMediumServesTheOriginal(): void
	{
		Configs::set('download_follows_full_photo_access', true);
		Configs::set('raw_download_enabled', true);
		$photo = $this->uploadPhoto(TestConstants::SAMPLE_FILE_MONGOLIA_IMAGE, $this->album5, 'mongolia.jpeg');
		self::assertFalse($photo->size_variants->hasMedium(), 'The sample must be smaller than the medium size.');
		$this->sharePublicly($this->album5, grants_full_photo_access: false);
		Auth::logout();

		$download = $this->download(photo_ids: [$photo->id], from_id: $this->album5->id, kind: DownloadVariantType::RAW);

		$download->assertHeader('Content-Length', filesize(base_path(TestConstants::SAMPLE_FILE_MONGOLIA_IMAGE)));
	}

	public function testCappedDownloadDeclaresTheServedFormat(): void
	{
		Configs::set('download_follows_full_photo_access', true);
		Configs::set('size_variant_format', 'webp');
		$photo = $this->uploadPhoto(TestConstants::SAMPLE_FILE_NIGHT_IMAGE, $this->album5, 'night.jpg');
		$medium = $this->largestMedium($photo);
		self::assertStringEndsWith('.webp', $medium->short_path, 'The medium must be generated as WebP.');
		$this->sharePublicly($this->album5, grants_full_photo_access: false);
		Auth::logout();

		$download = $this->download(photo_ids: [$photo->id], from_id: $this->album5->id, kind: DownloadVariantType::ORIGINAL);

		$download->assertHeader('Content-Length', $medium->filesize);
		$download->assertHeader('Content-Type', 'image/webp');
	}

	public function testFullPhotoAccessServesTheOriginal(): void
	{
		Configs::set('download_follows_full_photo_access', true);
		$photo = $this->uploadPhoto(TestConstants::SAMPLE_FILE_NIGHT_IMAGE, $this->album5, 'night.jpg');
		$this->sharePublicly($this->album5, grants_full_photo_access: true);
		Auth::logout();

		$download = $this->download(photo_ids: [$photo->id], from_id: $this->album5->id, kind: DownloadVariantType::ORIGINAL);

		$download->assertHeader('Content-Length', filesize(base_path(TestConstants::SAMPLE_FILE_NIGHT_IMAGE)));
	}

	public function testOwnerGetsTheOriginal(): void
	{
		Configs::set('download_follows_full_photo_access', true);
		$photo = $this->uploadPhoto(TestConstants::SAMPLE_FILE_NIGHT_IMAGE, $this->album5, 'night.jpg');
		$this->sharePublicly($this->album5, grants_full_photo_access: false);

		$download = $this->actingAs($this->admin)->download(photo_ids: [$photo->id], from_id: $this->album5->id, kind: DownloadVariantType::ORIGINAL);

		$download->assertHeader('Content-Length', filesize(base_path(TestConstants::SAMPLE_FILE_NIGHT_IMAGE)));
	}

	public function testPhotoArchiveIsCapped(): void
	{
		Configs::set('download_follows_full_photo_access', true);
		$night = $this->uploadPhoto(TestConstants::SAMPLE_FILE_NIGHT_IMAGE, $this->album5, 'night.jpg');
		$mongolia = $this->uploadPhoto(TestConstants::SAMPLE_FILE_MONGOLIA_IMAGE, $this->album5, 'mongolia.jpeg');
		$medium = $this->largestMedium($night);
		$this->sharePublicly($this->album5, grants_full_photo_access: false);
		Auth::logout();

		$download = $this->download(photo_ids: [$night->id, $mongolia->id], from_id: $this->album5->id, kind: DownloadVariantType::ORIGINAL);

		AssertableZipArchive::createFromResponse($download)->assertContainsFilesExactly([
			'night-' . $medium->width . 'x' . $medium->height . '.jpg' => ['size' => $medium->filesize],
			'mongolia.jpeg' => ['size' => filesize(base_path(TestConstants::SAMPLE_FILE_MONGOLIA_IMAGE))],
		]);
	}

	public function testAlbumArchiveCapsOnlyTheAlbumsWithoutFullPhotoAccess(): void
	{
		Configs::set('download_follows_full_photo_access', true);
		$album6 = Album::factory()->children_of($this->album5)->owned_by($this->admin)->create();
		$sunset = $this->uploadPhoto(TestConstants::SAMPLE_FILE_SUNSET_IMAGE, $this->album5, 'sunset.jpg');
		$night = $this->uploadPhoto(TestConstants::SAMPLE_FILE_NIGHT_IMAGE, $album6, 'night.jpg');
		$medium = $this->largestMedium($night);
		$this->sharePublicly($this->album5, grants_full_photo_access: true);
		$this->sharePublicly($album6, grants_full_photo_access: false);
		Auth::logout();

		$download = $this->download(album_ids: [$this->album5->id], kind: DownloadVariantType::ORIGINAL);

		AssertableZipArchive::createFromResponse($download)->assertContainsFilesExactly([
			$this->album5->title . '/sunset.jpg' => ['size' => $sunset->size_variants->getOriginal()->filesize],
			$this->album5->title . '/' . $album6->title . '/night.jpg' => ['size' => $medium->filesize],
		]);
	}

	public function testAlbumArchiveFallsBackToTheMediumWhenCapped(): void
	{
		Configs::set('download_follows_full_photo_access', true);
		$photo = $this->uploadPhoto(TestConstants::SAMPLE_FILE_NIGHT_IMAGE, $this->album5, 'night.jpg');
		$medium = $this->largestMedium($photo);
		// A missing variant falls back to the original, unless the download is capped.
		$photo->size_variants->getSizeVariant(SizeVariantType::SMALL2X)?->delete();
		$this->sharePublicly($this->album5, grants_full_photo_access: false);
		Auth::logout();

		$download = $this->download(album_ids: [$this->album5->id], kind: DownloadVariantType::SMALL2X);

		AssertableZipArchive::createFromResponse($download)->assertContainsFilesExactly([
			$this->album5->title . '/night.jpg' => ['size' => $medium->filesize],
		]);
	}
}
