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
use App\DTO\ImportMode;
use App\Enum\SizeVariantType;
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
use Illuminate\Testing\TestResponse;
use Tests\Constants\TestConstants;
use Tests\Feature_v2\Base\BaseApiWithDataTest;
use Tests\Traits\RequireSE;

/**
 * Feature 134 (DO-134-09, Q-134-24 A, S-134-49): the hashes of a version
 * that is no longer current are kept, so its file is still recognised: a
 * file of any version is a duplicate of its photo (N6, Q-134-23 A,
 * S-134-48, S-134-50 … 52).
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

	/** S-134-49 */
	public function testANewVersionKeepsTheHashesOfTheReplacedOne(): void
	{
		$photo = $this->firstPhoto();
		$first = $this->hashesOf($photo->id);

		$this->uploadInto($this->album, TestConstants::SAMPLE_FILE_TRAIN_IMAGE, 'IMG_1.jpg');

		self::assertSame([$this->originalId($photo->id, 1) => $first], $this->kept());
		self::assertNotSame($first, $this->hashesOf($photo->id));
	}

	/** DO-134-09: the kept pair is a model, reached from the original it belongs to. */
	public function testTheKeptHashesAreAModelOfTheirOriginal(): void
	{
		$photo = $this->firstPhoto();
		$first = $this->hashesOf($photo->id);
		$this->uploadInto($this->album, TestConstants::SAMPLE_FILE_TRAIN_IMAGE, 'IMG_1.jpg');

		$older = SizeVariant::allVersions()->findOrFail($this->originalId($photo->id, 1));
		$kept = $older->version_checksum;

		self::assertInstanceOf(PhotoVersionChecksum::class, $kept);
		self::assertSame($older->id, $kept->size_variant_id);
		self::assertSame($first, [$kept->checksum, $kept->original_checksum]);
		self::assertNull(SizeVariant::query()->findOrFail($this->originalId($photo->id, 0))->version_checksum, 'the current pair stays on the photo row');
	}

	/** S-134-49: the pair goes back onto the photo, no rehash, and the replaced one is kept. */
	public function testMakingAVersionCurrentTakesItsHashesBack(): void
	{
		$photo = $this->firstPhoto();
		// As after a rotation at placement: the file as received differs from the one stored,
		// so only the kept pair, not a rehash of the stored file, gives both values back.
		DB::table('photos')->where('id', '=', $photo->id)->update(['original_checksum' => str_repeat('a', 40)]);
		$first = $this->hashesOf($photo->id);
		$this->uploadInto($this->album, TestConstants::SAMPLE_FILE_TRAIN_IMAGE, 'IMG_1.jpg');
		$second = $this->hashesOf($photo->id);
		$second_original = $this->originalId($photo->id, 0);

		$this->assertCreated($this->actingAs($this->userMayUpload1)->postJson('Photo::restoreVersion', ['photo_id' => $photo->id, 'size_variant_id' => $this->originalId($photo->id, 1), 'from_id' => $this->album->id]));

		self::assertSame($first, $this->hashesOf($photo->id));
		self::assertSame([$second_original => $second], $this->kept());
	}

	/** S-134-49 */
	public function testDeletingAVersionRemovesItsHashes(): void
	{
		$photo = $this->firstPhoto();
		$this->uploadInto($this->album, TestConstants::SAMPLE_FILE_TRAIN_IMAGE, 'IMG_1.jpg');

		$this->assertNoContent($this->actingAs($this->userMayUpload1)->deleteJson('Photo::version', ['photo_id' => $photo->id, 'size_variant_id' => $this->originalId($photo->id, 1)]));

		self::assertSame([], $this->kept());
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
		$field = array_key_first(array_filter($first, fn (mixed $value, string $key): bool => $value !== null && $key !== 'checksum', ARRAY_FILTER_USE_BOTH));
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
		$row = Photo::query()->toBase()->where('id', '=', $photo_id)->first(['checksum', 'make', 'model', 'iso', 'aperture', 'focal', 'lens', 'taken_at']);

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
	 * @return array{0:string,1:string} the photo row's `checksum` and `original_checksum`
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
	 * @return array<int,array{0:string,1:string}> size variant id → kept `checksum` and `original_checksum`
	 */
	private function kept(): array
	{
		return DB::table(self::TABLE)
			->get()
			->mapWithKeys(fn (object $row): array => [(int) $row->size_variant_id => [$row->checksum, $row->original_checksum]])
			->all();
	}
}
