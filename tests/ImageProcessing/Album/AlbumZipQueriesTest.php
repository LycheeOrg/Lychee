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

declare(strict_types=1);

namespace Tests\ImageProcessing\Album;

use App\Enum\SmartAlbumType;
use App\Models\AccessPermission;
use App\Models\Album;
use App\Models\Configs;
use App\Models\Photo;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Tests\Constants\TestConstants;
use Tests\Feature_v2\Base\BaseApiWithDataTest;

/**
 * Album ZIP downloads must not run one query per photo, and must not
 * switch off Eloquent's strict mode for the requests that follow.
 */
class AlbumZipQueriesTest extends BaseApiWithDataTest
{
	private Album $sub_album;

	public function setUp(): void
	{
		parent::setUp();
		$this->sub_album = Album::factory()->children_of($this->album5)->owned_by($this->admin)->create();
		$this->uploadTo(TestConstants::SAMPLE_FILE_NIGHT_IMAGE, $this->album5->id);
		$this->uploadTo(TestConstants::SAMPLE_FILE_AARHUS, $this->album5->id);
		$this->uploadTo(TestConstants::SAMPLE_FILE_MONGOLIA_IMAGE, $this->sub_album->id);
	}

	public function testAlbumDownloadKeepsStrictMode(): void
	{
		$response = $this->actingAs($this->admin)->download(album_ids: [$this->album5->id]);
		$this->assertOk($response);

		static::assertTrue(Model::preventsLazyLoading(), 'An album download must not switch off lazy-loading prevention.');
	}

	public function testAlbumDownloadQueryCountDoesNotGrowWithPhotos(): void
	{
		// Warm-up: the first request fills caches the later ones reuse.
		$this->countQueriesOfDownload();
		$before = $this->countQueriesOfDownload();

		$this->uploadTo(TestConstants::SAMPLE_FILE_SUNSET_IMAGE, $this->album5->id);
		$this->uploadTo(TestConstants::SAMPLE_FILE_TRAIN_IMAGE, $this->album5->id);
		$this->uploadTo(TestConstants::SAMPLE_FILE_HOCHUFERWEG, $this->sub_album->id);

		static::assertSame($before, $this->countQueriesOfDownload());
	}

	public function testChunkedAlbumDownloadQueryCountDoesNotGrowWithPhotos(): void
	{
		Configs::set('download_archive_chunked', true);
		Configs::set('download_archive_chunk_size', 10);

		$this->countQueriesOfDownload(['chunk' => 1]);
		$before = $this->countQueriesOfDownload(['chunk' => 1]);

		$this->uploadTo(TestConstants::SAMPLE_FILE_SUNSET_IMAGE, $this->album5->id);
		$this->uploadTo(TestConstants::SAMPLE_FILE_TRAIN_IMAGE, $this->album5->id);
		$this->uploadTo(TestConstants::SAMPLE_FILE_HOCHUFERWEG, $this->sub_album->id);

		$after = $this->countQueriesOfDownload(['chunk' => 1]);

		Configs::set('download_archive_chunked', false);
		Configs::set('download_archive_chunk_size', 300);

		static::assertSame($before, $after);
	}

	public function testChunkedPartsHoldTheSameFilesAsTheFullDownload(): void
	{
		$full = AssertableZipArchive::createFromResponse($this->actingAs($this->admin)->download(album_ids: [$this->album5->id]));
		$full_names = $full->fileNames();

		Configs::set('download_archive_chunked', true);
		Configs::set('download_archive_chunk_size', 1);

		$chunk_names = [];
		for ($chunk = 1; $chunk <= 3; $chunk++) {
			$part = AssertableZipArchive::createFromResponse($this->actingAs($this->admin)->download(
				album_ids: [$this->album5->id],
				extra_params: ['chunk' => $chunk],
			));
			$chunk_names = array_merge($chunk_names, $part->fileNames());
		}

		Configs::set('download_archive_chunked', false);
		Configs::set('download_archive_chunk_size', 300);

		static::assertCount(3, $full_names);
		static::assertSame($full_names, $chunk_names);
	}

	public function testSmartAlbumDownloadChecksEachPhotoWithoutLazyLoading(): void
	{
		// Photos of userMayUpload1 in album1, which perm1 lets userMayUpload2 download.
		// Two of them: Eloquent only flags lazy loading on models fetched together with others.
		$this->uploadTo(TestConstants::SAMPLE_FILE_TRAIN_IMAGE, $this->album1->id, $this->userMayUpload1);
		$this->uploadTo(TestConstants::SAMPLE_FILE_HOCHUFERWEG, $this->album1->id, $this->userMayUpload1);
		$updated = Photo::query()
			->where('owner_id', '=', $this->userMayUpload1->id)
			->whereIn('title', [basename(TestConstants::SAMPLE_FILE_TRAIN_IMAGE), basename(TestConstants::SAMPLE_FILE_HOCHUFERWEG)])
			->update(['is_highlighted' => true]);
		static::assertSame(2, $updated);

		$zip = AssertableZipArchive::createFromResponse(
			$this->actingAs($this->userMayUpload2)->download(album_ids: [SmartAlbumType::HIGHLIGHTED->value])
		);

		$this->assertHasEntryEndingWith($zip, '/train.jpg');
		$this->assertHasEntryEndingWith($zip, '/hochuferweg.jpg');
		static::assertTrue(Model::preventsLazyLoading());
	}

	public function testSharedAlbumDownloadChecksEachSubAlbumWithoutLazyLoading(): void
	{
		// album1 gets two more children next to subAlbum1, each shared with userMayUpload2.
		$sub_a = Album::factory()->children_of($this->album1)->owned_by($this->userMayUpload1)->create();
		$sub_b = Album::factory()->children_of($this->album1)->owned_by($this->userMayUpload1)->create();
		foreach ([$sub_a, $sub_b] as $sub_album) {
			AccessPermission::factory()->for_user($this->userMayUpload2)->for_album($sub_album)->visible()->grants_download()->create();
		}
		$this->uploadTo(TestConstants::SAMPLE_FILE_TRAIN_IMAGE, $sub_a->id, $this->userMayUpload1);
		$this->uploadTo(TestConstants::SAMPLE_FILE_HOCHUFERWEG, $sub_b->id, $this->userMayUpload1);

		$zip = AssertableZipArchive::createFromResponse(
			$this->actingAs($this->userMayUpload2)->download(album_ids: [$this->album1->id])
		);

		$this->assertHasEntryEndingWith($zip, $sub_a->title . '/train.jpg');
		$this->assertHasEntryEndingWith($zip, $sub_b->title . '/hochuferweg.jpg');
		static::assertTrue(Model::preventsLazyLoading());
	}

	private function assertHasEntryEndingWith(AssertableZipArchive $zip, string $suffix): void
	{
		$matches = array_filter($zip->fileNames(), fn (string $name) => str_ends_with($name, $suffix));
		static::assertCount(1, $matches, 'Expected one entry ending with ' . $suffix . ' in: ' . implode(', ', $zip->fileNames()));
	}

	private function uploadTo(string $filename, string $album_id, ?User $user = null): void
	{
		$this->catchFailureSilence = [];
		$response = $this->actingAs($user ?? $this->admin)->upload('Photo', filename: $filename, album_id: $album_id, file_name: basename($filename));
		$this->assertCreated($response);
	}

	/**
	 * @param array<string,int> $extra_params
	 */
	private function countQueriesOfDownload(array $extra_params = []): int
	{
		DB::flushQueryLog();
		DB::enableQueryLog();
		$response = $this->actingAs($this->admin)->download(album_ids: [$this->album5->id], extra_params: $extra_params);
		$count = count(DB::getQueryLog());
		DB::disableQueryLog();
		$this->assertOk($response);

		return $count;
	}
}
