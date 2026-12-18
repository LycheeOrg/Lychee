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
use App\Models\Face;
use App\Models\Person;
use App\Models\Photo;
use App\Models\Tag;
use App\Models\TagAlbum;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\QueryExecuted;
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

	protected function setUp(): void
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

	public function testAlbumDownloadFetchesThePhotosOfEachAlbumOnce(): void
	{
		$photo_queries = $this->photoRowQueriesOf(function (): void {
			$this->assertOk($this->actingAs($this->admin)->download(album_ids: [$this->album5->id]));
		});

		// album5 and its sub-album: the request itself fetches no photo.
		static::assertCount(2, $photo_queries, implode("\n", $photo_queries));
	}

	public function testChunkCountFetchesNoPhoto(): void
	{
		$photo_queries = $this->photoRowQueriesOf(function (): void {
			$response = $this->actingAs($this->admin)->getJsonWithData('Zip/chunks', ['album_ids' => $this->album5->id]);
			$this->assertOk($response);
			$response->assertJson(['total_photos' => 3]);
		});

		// Counting only needs `count(*)` queries.
		static::assertCount(0, $photo_queries, implode("\n", $photo_queries));
	}

	public function testChunkStopsReadingAlbumsOnceItsSliceIsFull(): void
	{
		Configs::set('download_archive_chunked', true);
		Configs::set('download_archive_chunk_size', 2);

		// The two photos of album5 fill chunk 1: the walk must not go on to its sub-album.
		$sub_album_id = $this->sub_album->id;
		$read_sub_album = false;
		DB::listen(function (QueryExecuted $query) use ($sub_album_id, &$read_sub_album): void {
			$read_sub_album = $read_sub_album || in_array($sub_album_id, $query->bindings, true);
		});
		$zip = AssertableZipArchive::createFromResponse($this->actingAs($this->admin)->download(
			album_ids: [$this->album5->id],
			extra_params: ['chunk' => 1],
		));

		Configs::set('download_archive_chunked', false);
		Configs::set('download_archive_chunk_size', 300);

		static::assertCount(2, $zip->fileNames());
		static::assertFalse($read_sub_album, 'A full chunk must not read the albums after its last photo.');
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

	public function testTagAlbumDownloadHoldsItsTaggedPhotos(): void
	{
		$tag = Tag::factory()->with_name('zip-test')->create();
		$tag_album = TagAlbum::factory()->owned_by($this->userMayUpload1)->of_tags([$tag])->create();
		$this->uploadedPhotosInAlbum1()->each(fn (Photo $photo) => $photo->tags()->attach($tag));

		$zip = AssertableZipArchive::createFromResponse(
			$this->actingAs($this->userMayUpload1)->download(album_ids: [$tag_album->id])
		);

		static::assertCount(2, $zip->fileNames());
		$this->assertHasEntryEndingWith($zip, '/train.jpg');
		$this->assertHasEntryEndingWith($zip, '/hochuferweg.jpg');
	}

	public function testPersonAlbumDownloadHoldsThePhotosOfItsPersons(): void
	{
		Configs::set('ai_vision_enabled', '1');
		Configs::set('ai_vision_face_enabled', '1');
		$person = Person::factory()->create(['name' => 'Zip', 'is_searchable' => true]);
		$this->uploadedPhotosInAlbum1()->each(fn (Photo $photo) => Face::factory()->for_photo($photo)->for_person($person)->create());
		$created = $this->actingAs($this->userMayUpload1)->postJson('PersonAlbum', [
			'title' => 'zip_person_album',
			'persons' => [$person->id],
			'is_and' => false,
		]);
		$this->assertOk($created);

		$zip = AssertableZipArchive::createFromResponse(
			$this->actingAs($this->userMayUpload1)->download(album_ids: [$created->getOriginalContent()])
		);

		static::assertCount(2, $zip->fileNames());
		$this->assertHasEntryEndingWith($zip, '/train.jpg');
		$this->assertHasEntryEndingWith($zip, '/hochuferweg.jpg');
	}

	public function testPersonAlbumDownloadSkipsPhotosTheUserMayOnlyView(): void
	{
		$person_album_id = $this->personAlbumWithAViewOnlyPhoto();

		$response = null;
		$photo_queries = $this->photoRowQueriesOf(function () use (&$response, $person_album_id): void {
			$response = $this->actingAs($this->userMayUpload2)->download(album_ids: [$person_album_id]);
		});
		$zip = AssertableZipArchive::createFromResponse($response);

		static::assertCount(1, $zip->fileNames(), 'Only the photo the user may download belongs in the archive: ' . implode(', ', $zip->fileNames()));
		$this->assertHasEntryEndingWith($zip, '/hochuferweg.jpg');
		// The photos of the person album, once: the covers and thumbs of their albums are not read.
		static::assertCount(1, $photo_queries, implode("\n", $photo_queries));
	}

	public function testPersonAlbumChunkCountSkipsPhotosTheUserMayOnlyView(): void
	{
		$person_album_id = $this->personAlbumWithAViewOnlyPhoto();
		Configs::set('download_archive_chunk_size', 1);

		$response = null;
		$photo_queries = $this->photoRowQueriesOf(function () use (&$response, $person_album_id): void {
			$response = $this->actingAs($this->userMayUpload2)->getJsonWithData('Zip/chunks', ['album_ids' => $person_album_id]);
		});

		Configs::set('download_archive_chunk_size', 300);
		$this->assertOk($response);
		// One chunk per photo the archive holds: none for the photo it skips.
		$response->assertExactJson(['total_chunks' => 1, 'total_photos' => 1]);
		static::assertTrue(Model::preventsLazyLoading());
		// The photos of the person album, once: the covers and thumbs of their albums are not read.
		static::assertCount(1, $photo_queries, implode("\n", $photo_queries));
	}

	/**
	 * Uploads two photos of userMayUpload1 into album1 and returns them.
	 *
	 * @return Collection<int,Photo>
	 */
	private function uploadedPhotosInAlbum1(): Collection
	{
		return new Collection([
			$this->uploadPhoto(TestConstants::SAMPLE_FILE_TRAIN_IMAGE, $this->album1->id, $this->userMayUpload1),
			$this->uploadPhoto(TestConstants::SAMPLE_FILE_HOCHUFERWEG, $this->album1->id, $this->userMayUpload1),
		]);
	}

	/**
	 * A person album of userMayUpload2 holding two photos of its person: one in
	 * an album of userMayUpload1 that userMayUpload2 may view but not download
	 * from, and one of their own.
	 *
	 * @return string the person album id
	 */
	private function personAlbumWithAViewOnlyPhoto(): string
	{
		Configs::set('ai_vision_enabled', '1');
		Configs::set('ai_vision_face_enabled', '1');
		$person = Person::factory()->create(['name' => 'Zip', 'is_searchable' => true]);

		$view_only = Album::factory()->as_root()->owned_by($this->userMayUpload1)->create();
		AccessPermission::factory()->for_user($this->userMayUpload2)->for_album($view_only)->visible()->create();
		$viewed = $this->uploadPhoto(TestConstants::SAMPLE_FILE_TRAIN_IMAGE, $view_only->id, $this->userMayUpload1);
		$own = $this->uploadPhoto(TestConstants::SAMPLE_FILE_HOCHUFERWEG, $this->album2->id, $this->userMayUpload2);
		foreach ([$viewed, $own] as $photo) {
			Face::factory()->for_photo($photo)->for_person($person)->create();
		}

		$created = $this->actingAs($this->userMayUpload2)->postJson('PersonAlbum', [
			'title' => 'zip_person_album',
			'persons' => [$person->id],
			'is_and' => false,
		]);
		$this->assertOk($created);

		return $created->getOriginalContent();
	}

	/**
	 * Uploads a sample file and returns its photo (titled after the file name).
	 */
	private function uploadPhoto(string $filename, string $album_id, User $owner): Photo
	{
		$this->uploadTo($filename, $album_id, $owner);

		return Photo::query()->where('owner_id', '=', $owner->id)->where('title', '=', basename($filename))->sole();
	}

	private function assertHasEntryEndingWith(AssertableZipArchive $zip, string $suffix): void
	{
		$matches = array_filter($zip->fileNames(), fn (string $name): bool => str_ends_with($name, $suffix));
		static::assertCount(1, $matches, 'Expected one entry ending with ' . $suffix . ' in: ' . implode(', ', $zip->fileNames()));
	}

	private function uploadTo(string $filename, string $album_id, ?User $user = null): void
	{
		$this->catchFailureSilence = [];
		$response = $this->actingAs($user ?? $this->admin)->upload('Photo', filename: $filename, album_id: $album_id, file_name: basename($filename));
		$this->assertCreated($response);
	}

	/**
	 * The queries that fetch photo rows (not counts) while `$action` runs, without identifier quotes:
	 * relation queries select `photos.*`, plain model queries select `*` from `photos`.
	 *
	 * @return list<string>
	 */
	private function photoRowQueriesOf(callable $action): array
	{
		DB::flushQueryLog();
		DB::enableQueryLog();
		$action();
		$queries = array_map(fn (array $query) => str_replace(['"', '`'], '', $query['query']), DB::getQueryLog());
		DB::disableQueryLog();

		return array_values(array_filter($queries, fn (string $sql): bool => str_starts_with($sql, 'select photos.*') || str_starts_with($sql, 'select * from photos ')));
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
