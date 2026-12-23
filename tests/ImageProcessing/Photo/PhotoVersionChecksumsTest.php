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

namespace Tests\ImageProcessing\Photo;

use App\Actions\Photo\Create;
use App\Actions\Photo\LiveVideo;
use App\DTO\ImportMode;
use App\Enum\SizeVariantType;
use App\Enum\StorageDiskType;
use App\Enum\UserUploadTrustLevel;
use App\Exceptions\PhotoResyncedException;
use App\Exceptions\PhotoSkippedException;
use App\Image\Files\NativeLocalFile;
use App\Models\Album;
use App\Models\Configs;
use App\Models\Photo;
use App\Models\PhotoVersionChecksum;
use App\Models\SizeVariant;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Tests\Constants\TestConstants;
use Tests\Feature_v2\Base\BaseApiWithDataTest;
use Tests\Traits\RequireSE;

/**
 * Feature 136 (FR-136-01 … 06, S-136-01 … 05): the hashes of a photo's
 * file live in `photo_version_checksums`, under the original of each
 * version, and nowhere on `photos`. Feature 134 (N6, Q-134-23 A, S-134-48,
 * S-134-50 … 52): a file of any version is a duplicate of its photo.
 */
class PhotoVersionChecksumsTest extends BaseApiWithDataTest
{
	use RequireSE;

	private const TABLE = 'photo_version_checksums';

	private Album $album;

	protected function setUp(): void
	{
		parent::setUp();
		$this->requireSe();
		Configs::set('photo_versioning_enabled', '1');
		$this->album = Album::factory()->as_root()->owned_by($this->userMayUpload1)->create();
	}

	protected function tearDown(): void
	{
		Configs::set('photo_versioning_enabled', '0');
		$this->resetSe();
		parent::tearDown();
	}

	/** S-136-01 */
	public function testAnUploadWritesThePairUnderItsOriginal(): void
	{
		$photo = $this->firstPhoto();
		$hash = \Safe\sha1_file(base_path(TestConstants::SAMPLE_FILE_MONGOLIA_IMAGE));

		self::assertSame([$this->originalId($photo->id, 0) => [$hash, $hash]], $this->kept());
		self::assertSame([$hash, $hash], $this->hashesOf($photo->id));
		self::assertFalse(Schema::hasColumn('photos', 'checksum'));
		self::assertFalse(Schema::hasColumn('photos', 'original_checksum'));
	}

	/** S-136-03 */
	public function testANewVersionLeavesTheHashesOfTheReplacedOneInPlace(): void
	{
		$photo = $this->firstPhoto();
		$first = $this->hashesOf($photo->id);
		$first_original = $this->originalId($photo->id, 0);

		$this->uploadInto($this->album, TestConstants::SAMPLE_FILE_TRAIN_IMAGE, 'IMG_1.jpg');

		$train = \Safe\sha1_file(base_path(TestConstants::SAMPLE_FILE_TRAIN_IMAGE));
		self::assertSame($first_original, $this->originalId($photo->id, 1));
		self::assertSame([$first_original => $first, $this->originalId($photo->id, 0) => [$train, $train]], $this->kept());
		self::assertSame([$train, $train], $this->hashesOf($photo->id));
	}

	/** S-136-05: a rotation recreates the original, the new row keeps the hash of the file as received. */
	public function testARotationKeepsTheHashOfTheFileAsReceived(): void
	{
		$photo = $this->firstPhoto();
		[$stored, $received] = $this->hashesOf($photo->id);
		Configs::set('editor_enabled', true);

		$response = $this->actingAs($this->userMayUpload1)->postJson('Photo::rotate', ['photo_id' => $photo->id, 'direction' => 1, 'from_id' => $this->album->id]);
		Configs::set('editor_enabled', false);
		$this->assertCreated($response);

		[$new_stored, $new_received] = $this->hashesOf($photo->id);
		self::assertNotSame($stored, $new_stored);
		self::assertSame($received, $new_received);
		self::assertSame([$this->originalId($photo->id, 0) => [$new_stored, $new_received]], $this->kept());
	}

	/** S-136-05: the photos sharing the stored file follow the rotation, each keeping its own as-received hash. */
	public function testARotationUpdatesThePhotosSharingTheStoredHash(): void
	{
		$photo = $this->firstPhoto();
		[$stored] = $this->hashesOf($photo->id);
		$twin = Photo::factory()->owned_by($this->userMayUpload1)->with_checksum($stored)->in($this->album)->create();
		DB::table(self::TABLE)->where('size_variant_id', '=', $this->originalId($twin->id, 0))->update(['original_checksum' => str_repeat('b', 40)]);
		Configs::set('editor_enabled', true);

		$response = $this->actingAs($this->userMayUpload1)->postJson('Photo::rotate', ['photo_id' => $photo->id, 'direction' => 1, 'from_id' => $this->album->id]);
		Configs::set('editor_enabled', false);
		$this->assertCreated($response);

		[$new_stored] = $this->hashesOf($photo->id);
		self::assertNotSame($stored, $new_stored);
		self::assertSame([$new_stored, str_repeat('b', 40)], $this->hashesOf($twin->id));
	}

	/** Feature 137, N4: a live photo sharing the stored file keeps its live video when the other photo is rotated. */
	public function testARotationLeavesTheLiveVideoOfAPhotoSharingTheStoredHash(): void
	{
		$photo = $this->firstPhoto();
		[$stored] = $this->hashesOf($photo->id);
		$twin = Photo::factory()->owned_by($this->userMayUpload1)->with_checksum($stored)->in($this->album)->create();
		$live = resolve(LiveVideo::class)->attach($twin, 'original/ab/cd/twin.mov', StorageDiskType::LOCAL, 1000, str_repeat('c', 40));
		Configs::set('editor_enabled', true);

		$response = $this->actingAs($this->userMayUpload1)->postJson('Photo::rotate', ['photo_id' => $photo->id, 'direction' => 1, 'from_id' => $this->album->id]);
		Configs::set('editor_enabled', false);
		$this->assertCreated($response);

		self::assertNotSame($stored, $this->hashesOf($twin->id)[0], 'the twin followed the rotation');
		self::assertSame($live->id, (int) DB::table('size_variants')->where('photo_id', '=', $twin->id)->where('type', '=', SizeVariantType::LIVE->value)->value('id'));
		self::assertSame(str_repeat('c', 40), DB::table(self::TABLE)->where('size_variant_id', '=', $live->id)->value('checksum'));
	}

	/** S-136-10, NFR-136-01: the pairs of a listing come in one query, not one per photo. */
	public function testAListingReadsThePairsInOneQuery(): void
	{
		Photo::factory()->count(3)->owned_by($this->userMayUpload1)->in($this->album)->create();
		$ids = $this->photosIn($this->album);
		DB::enableQueryLog();

		$photos = Photo::query()->with('size_variants')->whereIn('id', $ids)->get();
		$pairs = $photos->map(fn (Photo $photo): array => [$photo->checksum, $photo->original_checksum])->all();

		$queries = DB::getQueryLog();
		DB::disableQueryLog();
		self::assertCount(3, $pairs);
		self::assertNotContains(null, array_merge(...$pairs));
		self::assertCount(3, $queries, 'photos, size variants, hashes');
	}

	/** DO-134-09, FR-136-01: the pair is a model, reached from the original it belongs to, current or not. */
	public function testTheHashesAreAModelOfTheirOriginal(): void
	{
		$photo = $this->firstPhoto();
		$first = $this->hashesOf($photo->id);
		$this->uploadInto($this->album, TestConstants::SAMPLE_FILE_TRAIN_IMAGE, 'IMG_1.jpg');

		$older = SizeVariant::allVersions()->findOrFail($this->originalId($photo->id, 1));
		$kept = $older->version_checksum;

		self::assertInstanceOf(PhotoVersionChecksum::class, $kept);
		self::assertSame($older->id, $kept->size_variant_id);
		self::assertSame($first, [$kept->checksum, $kept->original_checksum]);
		$current = SizeVariant::query()->findOrFail($this->originalId($photo->id, 0))->version_checksum;
		self::assertInstanceOf(PhotoVersionChecksum::class, $current);
		self::assertSame($this->hashesOf($photo->id), [$current->checksum, $current->original_checksum]);
	}

	/** S-136-04: no row is written or deleted, the photo reads the pair of the version made current. */
	public function testMakingAVersionCurrentMovesNoHash(): void
	{
		$photo = $this->firstPhoto();
		// As after a rotation at placement: the file as received differs from the one stored,
		// so only the row, not a rehash of the stored file, gives both values.
		DB::table(self::TABLE)->where('size_variant_id', '=', $this->originalId($photo->id, 0))->update(['original_checksum' => str_repeat('a', 40)]);
		$first = $this->hashesOf($photo->id);
		$this->uploadInto($this->album, TestConstants::SAMPLE_FILE_TRAIN_IMAGE, 'IMG_1.jpg');
		$rows = $this->kept();

		$this->assertCreated($this->actingAs($this->userMayUpload1)->postJson('Photo::restoreVersion', ['photo_id' => $photo->id, 'size_variant_id' => $this->originalId($photo->id, 1), 'from_id' => $this->album->id]));

		self::assertSame($first, $this->hashesOf($photo->id));
		self::assertSame($rows, $this->kept());
	}

	/** FR-134-16: a version whose original has no row (made before the hashes were kept) gets both from its file. */
	public function testMakingAVersionWithoutARowCurrentHashesItsFile(): void
	{
		$photo = $this->firstPhoto();
		$this->uploadInto($this->album, TestConstants::SAMPLE_FILE_TRAIN_IMAGE, 'IMG_1.jpg');
		DB::table(self::TABLE)->where('size_variant_id', '=', $this->originalId($photo->id, 1))->delete();

		$this->assertCreated($this->actingAs($this->userMayUpload1)->postJson('Photo::restoreVersion', ['photo_id' => $photo->id, 'size_variant_id' => $this->originalId($photo->id, 1), 'from_id' => $this->album->id]));

		$hash = \Safe\sha1_file(base_path(TestConstants::SAMPLE_FILE_MONGOLIA_IMAGE));
		self::assertSame([$hash, $hash], $this->hashesOf($photo->id));
	}

	/** S-134-49 */
	public function testDeletingAVersionRemovesItsHashes(): void
	{
		$photo = $this->firstPhoto();
		$this->uploadInto($this->album, TestConstants::SAMPLE_FILE_TRAIN_IMAGE, 'IMG_1.jpg');
		$current = $this->originalId($photo->id, 0);

		$this->assertNoContent($this->actingAs($this->userMayUpload1)->deleteJson('Photo::version', ['photo_id' => $photo->id, 'size_variant_id' => $this->originalId($photo->id, 1)]));

		self::assertSame([$current], array_keys($this->kept()));
	}

	/** S-134-48, the owner's scenario 4: the first file into another album joins the photo there. */
	public function testTheFileOfAnOlderVersionIntoAnotherAlbumIsADuplicateOfItsPhoto(): void
	{
		$photo = $this->photoWithTwoVersions();
		$album_b = Album::factory()->as_root()->owned_by($this->userMayUpload1)->create();
		$photo_count = Photo::query()->count();

		$response = $this->uploadInto($album_b, TestConstants::SAMPLE_FILE_MONGOLIA_IMAGE, 'IMG_1.jpeg');

		self::assertSame($photo_count, Photo::query()->count(), 'no new photo');
		self::assertSame([$photo->id], $this->photosIn($album_b));
		self::assertSame([0, 1], $this->versions($photo->id));
		self::assertSame([4032, 3024], $this->currentSize($photo->id), 'the current version is shown');
		self::assertSame(['duplicate', $photo->id], $this->statusOf($response->json('expected_id')));
	}

	/** S-134-48: with `skip_duplicates`, the upload is skipped and the other album gets nothing. */
	public function testTheFileOfAnOlderVersionIsSkippedWhenDuplicatesAreSkipped(): void
	{
		$this->photoWithTwoVersions();
		$album_b = Album::factory()->as_root()->owned_by($this->userMayUpload1)->create();
		Configs::set('skip_duplicates', '1');

		$response = $this->actingAs($this->userMayUpload1)->upload('Photo', filename: TestConstants::SAMPLE_FILE_MONGOLIA_IMAGE, album_id: $album_b->id, file_name: 'IMG_1.jpeg');

		$this->assertConflict($response);
		self::assertSame([], $this->photosIn($album_b));
		Configs::set('skip_duplicates', '0');
	}

	/** S-134-50: a match on an older version never writes that version's metadata onto the photo. */
	public function testAnImportWithResyncLeavesThePhotoAsItIs(): void
	{
		$photo = $this->firstPhoto();
		$first = $this->fileFields($photo->id);
		$this->uploadInto($this->album, TestConstants::SAMPLE_FILE_TRAIN_IMAGE, 'IMG_1.jpg');
		// A resync only fills empty fields: empty one the first file has, so a resync would refill it.
		$field = array_key_first(array_filter($first, fn (mixed $value, string $key): bool => $value !== null, ARRAY_FILTER_USE_BOTH));
		self::assertNotNull($field, 'the first file carries metadata');
		DB::table('photos')->where('id', '=', $photo->id)->update([$field => null]);
		$current = $this->fileFields($photo->id);
		$album_b = Album::factory()->as_root()->owned_by($this->userMayUpload1)->create();
		$create = new Create(new ImportMode(skip_duplicates: true, resync_metadata: true), $this->userMayUpload1->id, UserUploadTrustLevel::TRUSTED);

		try {
			$create->add(new NativeLocalFile(base_path(TestConstants::SAMPLE_FILE_MONGOLIA_IMAGE)), $album_b);
			self::fail('A duplicate is skipped.');
		} catch (PhotoSkippedException|PhotoResyncedException $e) {
			self::assertNotInstanceOf(PhotoResyncedException::class, $e, 'no resync');
		}

		self::assertSame($current, $this->fileFields($photo->id));
	}

	/** S-134-51: an older version of a photo in the trash matches nothing. */
	public function testTheFileOfAnOlderVersionOfATrashedPhotoIsANewPhoto(): void
	{
		$photo = $this->photoWithTwoVersions();
		DB::table('trashed_photos')->insert(['photo_id' => $photo->id, 'trashed_at' => now()]);
		$album_b = Album::factory()->as_root()->owned_by($this->userMayUpload1)->create();

		$this->uploadInto($album_b, TestConstants::SAMPLE_FILE_MONGOLIA_IMAGE, 'IMG_1.jpeg');

		$in_b = $this->photosIn($album_b);
		self::assertCount(1, $in_b);
		self::assertNotSame($photo->id, $in_b[0]);
	}

	/** S-134-51: a sold original detached from its photo belongs to no photo. */
	public function testADetachedOriginalMatchesNothing(): void
	{
		$photo = $this->photoWithTwoVersions();
		SizeVariant::allVersions()->whereKey($this->originalId($photo->id, 1))->update(['photo_id' => null]);
		$album_b = Album::factory()->as_root()->owned_by($this->userMayUpload1)->create();

		$this->uploadInto($album_b, TestConstants::SAMPLE_FILE_MONGOLIA_IMAGE, 'IMG_1.jpeg');

		$in_b = $this->photosIn($album_b);
		self::assertCount(1, $in_b);
		self::assertNotSame($photo->id, $in_b[0]);
	}

	/** S-134-52: uploaded on purpose as a version, an older version's file is a duplicate (FR-134-20). */
	public function testAnOlderVersionsFileUploadedAsAVersionIsADuplicate(): void
	{
		$photo = $this->photoWithTwoVersions();

		$response = $this->actingAs($this->userMayUpload1)->upload('Photo::version', data: [
			'photo_id' => $photo->id,
			'file' => static::createUploadedFile(TestConstants::SAMPLE_FILE_MONGOLIA_IMAGE),
			'file_last_modified_time' => 1678824303000,
			'file_name' => 'restored.jpeg',
			'uuid_name' => '',
			'extension' => '',
			'chunk_number' => 1,
			'total_chunks' => 1,
		]);
		$this->assertCreated($response);

		self::assertSame([0, 1], $this->versions($photo->id));
		self::assertSame(['duplicate', $photo->id], $this->statusOf($response->json('expected_id')));
	}

	/**
	 * `IMG_1` in the album: Mongolia, then the train as its current version.
	 */
	private function photoWithTwoVersions(): Photo
	{
		$photo = $this->firstPhoto();
		$this->uploadInto($this->album, TestConstants::SAMPLE_FILE_TRAIN_IMAGE, 'IMG_1.jpg');
		self::assertSame([0, 1], $this->versions($photo->id));

		return $photo;
	}

	/**
	 * @return string[]
	 */
	private function photosIn(Album $album): array
	{
		return DB::table('photo_album')->where('album_id', '=', $album->id)->orderBy('photo_id')->pluck('photo_id')->all();
	}

	/**
	 * @return int[]
	 */
	private function versions(string $photo_id): array
	{
		return SizeVariant::allVersions()->where('photo_id', '=', $photo_id)->distinct()->orderBy('version')->pluck('version')->map(fn ($v): int => (int) $v)->all();
	}

	/**
	 * @return array{0:int,1:int}
	 */
	private function currentSize(string $photo_id): array
	{
		$original = SizeVariant::query()->where('photo_id', '=', $photo_id)->where('type', '=', SizeVariantType::ORIGINAL)->firstOrFail();

		return [$original->width, $original->height];
	}

	/**
	 * @return array<string,mixed> the photo's fields read from its file
	 */
	private function fileFields(string $photo_id): array
	{
		$row = Photo::query()->toBase()->where('id', '=', $photo_id)->first(['make', 'model', 'iso', 'aperture', 'focal', 'lens', 'taken_at']);

		return (array) $row;
	}

	/**
	 * @return array{0:string,1:string|null} status and photo id recorded for an upload
	 */
	private function statusOf(string $expected_id): array
	{
		$response = $this->actingAs($this->userMayUpload1)->getJsonWithData('Photo::uploadStatus', ['photo_ids' => [$expected_id]]);
		$this->assertOk($response);

		return [$response->json('0.status'), $response->json('0.photo_id')];
	}

	/**
	 * `IMG_1` (Mongolia) in the album, by its owner.
	 */
	private function firstPhoto(): Photo
	{
		$response = $this->uploadInto($this->album, TestConstants::SAMPLE_FILE_MONGOLIA_IMAGE, 'IMG_1.jpeg');

		return Photo::query()->findOrFail($response->json('expected_id'));
	}

	private function uploadInto(Album $album, string $sample, string $name, ?User $user = null): TestResponse
	{
		$response = $this->actingAs($user ?? $this->userMayUpload1)->upload('Photo', filename: $sample, album_id: $album->id, file_name: $name);
		$this->assertCreated($response);

		return $response;
	}

	/**
	 * @return array{0:string|null,1:string|null} the photo's `checksum` and `original_checksum`
	 */
	private function hashesOf(string $photo_id): array
	{
		$photo = Photo::query()->findOrFail($photo_id);

		return [$photo->checksum, $photo->original_checksum];
	}

	private function originalId(string $photo_id, int $version): int
	{
		return (int) SizeVariant::allVersions()
			->where('photo_id', '=', $photo_id)
			->where('version', '=', $version)
			->where('type', '=', SizeVariantType::ORIGINAL)
			->value('id');
	}

	/**
	 * @return array<int,array{0:string,1:string}> size variant id → `checksum` and `original_checksum`, for the album's photos
	 */
	private function kept(): array
	{
		return DB::table(self::TABLE)
			->whereIn('size_variant_id', SizeVariant::allVersions()->toBase()->whereIn('photo_id', $this->photosIn($this->album))->select('id'))
			->orderBy('size_variant_id')
			->get()
			->mapWithKeys(fn (object $row): array => [(int) $row->size_variant_id => [$row->checksum, $row->original_checksum]])
			->all();
	}
}
