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

use App\Enum\SizeVariantType;
use App\Enum\UserUploadTrustLevel;
use App\Models\Album;
use App\Models\Configs;
use App\Models\Photo;
use App\Models\SizeVariant;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use LycheeVerify\Contract\Status;
use Tests\Constants\TestConstants;
use Tests\Feature_v2\Base\BaseApiWithDataTest;
use Tests\Traits\RequireSE;

/**
 * Feature 134 (FR-134-20, S-134-41 … 44): a file uploaded on purpose as the
 * new version of a photo, whatever its name.
 */
class PhotoVersionManualUploadTest extends BaseApiWithDataTest
{
	use RequireSE;

	protected function setUp(): void
	{
		parent::setUp();
		$this->requireSe();
		Configs::set('photo_versioning_enabled', '1');
	}

	protected function tearDown(): void
	{
		Configs::set('photo_versioning_enabled', '0');
		$this->resetSe();
		parent::tearDown();
	}

	/** S-134-42 */
	public function testAVersionUploadNeedsSe(): void
	{
		$this->requireSe(Status::FREE_EDITION);

		$this->assertStatus($this->uploadVersion($this->userMayUpload1, $this->sharedPhoto()), 402);
	}

	/** S-134-42 */
	public function testGuestsCannotUploadAVersion(): void
	{
		$this->assertUnauthorized($this->uploadVersion(null, $this->sharedPhoto()));
	}

	/** S-134-42 (Q-134-20 B): the setting governs versions uploaded on purpose too. */
	public function testWithTheSettingOffNoVersionIsUploaded(): void
	{
		Configs::set('photo_versioning_enabled', '0');

		$this->assertForbidden($this->uploadVersion($this->userMayUpload1, $this->sharedPhoto()));
	}

	/** S-134-42: `userMayUpload2` may edit the photo through a share, but does not own it. */
	public function testASharedEditorCannotUploadAVersion(): void
	{
		$this->assertForbidden($this->uploadVersion($this->userMayUpload2, $this->sharedPhoto()));
	}

	/** S-134-42: moderated uploads cannot replace an image (ADR-134-01). */
	public function testAnOwnerWhoseUploadsAreCheckedCannotUploadAVersion(): void
	{
		$this->userMayUpload1->upload_trust_level = UserUploadTrustLevel::CHECK;
		$this->userMayUpload1->save();

		$this->assertForbidden($this->uploadVersion($this->userMayUpload1, $this->sharedPhoto()));
	}

	/** S-134-42 */
	public function testAnUnknownPhotoGetsNoVersion(): void
	{
		$this->assertNotFound($this->uploadVersion($this->userMayUpload1, 'aaaaaaaaaaaaaaaaaaaaaaaa'));
	}

	/** S-134-42: a photo in the trash is not found (Feature 119). */
	public function testATrashedPhotoGetsNoVersion(): void
	{
		$photo_id = $this->sharedPhoto();
		DB::table('trashed_photos')->insert(['photo_id' => $photo_id, 'trashed_at' => now()]);

		$this->assertNotFound($this->uploadVersion($this->userMayUpload1, $photo_id));
	}

	/** S-134-41: the file's name plays no part; the photo keeps its id and albums. */
	public function testAFileOfAnotherNameBecomesANewVersion(): void
	{
		$album = Album::factory()->as_root()->owned_by($this->userMayUpload1)->create();
		$photo = $this->uploadPhoto($this->userMayUpload1, $album->id, TestConstants::SAMPLE_FILE_MONGOLIA_IMAGE, 'IMG_1.jpeg');
		$photo_count = Photo::query()->count();

		$response = $this->uploadVersion($this->userMayUpload1, $photo->id, TestConstants::SAMPLE_FILE_TRAIN_IMAGE, 'edit-final.jpg');
		$this->assertCreated($response);

		self::assertSame($photo_count, Photo::query()->count(), 'no new photo');
		self::assertSame([$photo->id], DB::table('photo_album')->where('album_id', '=', $album->id)->pluck('photo_id')->all());
		self::assertSame([0, 1], $this->versions($photo->id));
		$original = SizeVariant::query()->where('photo_id', '=', $photo->id)->where('type', '=', SizeVariantType::ORIGINAL)->firstOrFail();
		self::assertSame([4032, 3024], [$original->width, $original->height]);
		self::assertSame(['versioned', $photo->id], $this->statusOf($this->userMayUpload1, $response->json('expected_id')));
	}

	/** S-134-41: no album needed, a photo in Unsorted gets a version too. */
	public function testAPhotoInNoAlbumGetsAVersion(): void
	{
		$photo = $this->uploadPhoto($this->userMayUpload1, null, TestConstants::SAMPLE_FILE_MONGOLIA_IMAGE, 'IMG_1.jpeg');

		$this->assertCreated($this->uploadVersion($this->userMayUpload1, $photo->id, TestConstants::SAMPLE_FILE_TRAIN_IMAGE, 'other.jpg'));

		self::assertSame([0, 1], $this->versions($photo->id));
	}

	/** S-134-42: an admin may upload a version of another user's photo. */
	public function testAnAdminUploadsAVersionOfAnotherUsersPhoto(): void
	{
		$photo = $this->uploadPhoto($this->userMayUpload1, null, TestConstants::SAMPLE_FILE_MONGOLIA_IMAGE, 'IMG_1.jpeg');

		$this->assertCreated($this->uploadVersion($this->admin, $photo->id, TestConstants::SAMPLE_FILE_TRAIN_IMAGE, 'other.jpg'));

		self::assertSame([0, 1], $this->versions($photo->id));
		self::assertSame($this->userMayUpload1->id, Photo::query()->findOrFail($photo->id)->owner_id);
	}

	/** S-134-43 (Q-134-21 B): a version keeps the photo's media kind. */
	public function testAVideoIsNoVersionOfAnImage(): void
	{
		$photo = $this->uploadPhoto($this->userMayUpload1, null, TestConstants::SAMPLE_FILE_MONGOLIA_IMAGE, 'IMG_1.jpeg');
		$photo_count = Photo::query()->count();

		$response = $this->uploadVersion($this->userMayUpload1, $photo->id, TestConstants::SAMPLE_FILE_TRAIN_VIDEO, 'clip.mov');

		$this->assertUnprocessable($response);
		self::assertSame('A new version must be of the same media kind as the photo.', $response->json('message'));
		self::assertSame($photo_count, Photo::query()->count(), 'no new photo');
		self::assertSame([0], $this->versions($photo->id));
	}

	/** S-134-44 (Q-134-21 B): the current file follows the duplicate rule, no version. */
	public function testTheCurrentFileIsADuplicate(): void
	{
		$photo = $this->uploadPhoto($this->userMayUpload1, null, TestConstants::SAMPLE_FILE_MONGOLIA_IMAGE, 'IMG_1.jpeg');

		$response = $this->uploadVersion($this->userMayUpload1, $photo->id, TestConstants::SAMPLE_FILE_MONGOLIA_IMAGE, 'again.jpeg');
		$this->assertCreated($response);

		self::assertSame([0], $this->versions($photo->id));
		self::assertSame(['duplicate', $photo->id], $this->statusOf($this->userMayUpload1, $response->json('expected_id')));
	}

	/**
	 * S-134-44: with `skip_duplicates`, the duplicate is skipped; on a `sync`
	 * queue the last chunk is answered 409, as for `POST /Photo`.
	 */
	public function testTheCurrentFileIsSkippedWhenDuplicatesAreSkipped(): void
	{
		Configs::set('skip_duplicates', '1');
		$photo = $this->uploadPhoto($this->userMayUpload1, null, TestConstants::SAMPLE_FILE_MONGOLIA_IMAGE, 'IMG_1.jpeg');

		$response = $this->uploadVersion($this->userMayUpload1, $photo->id, TestConstants::SAMPLE_FILE_MONGOLIA_IMAGE, 'again.jpeg');

		$this->assertConflict($response);
		self::assertSame([0], $this->versions($photo->id));
		Configs::set('skip_duplicates', '0');
	}

	/** S-134-44: another photo's file is a duplicate of that photo, which joins no album. */
	public function testAnotherPhotosFileIsADuplicate(): void
	{
		$album = Album::factory()->as_root()->owned_by($this->userMayUpload1)->create();
		$photo = $this->uploadPhoto($this->userMayUpload1, null, TestConstants::SAMPLE_FILE_MONGOLIA_IMAGE, 'IMG_1.jpeg');
		$other = $this->uploadPhoto($this->userMayUpload1, $album->id, TestConstants::SAMPLE_FILE_NIGHT_IMAGE, 'night.jpg');

		$response = $this->uploadVersion($this->userMayUpload1, $photo->id, TestConstants::SAMPLE_FILE_NIGHT_IMAGE, 'night.jpg');
		$this->assertCreated($response);

		self::assertSame([0], $this->versions($photo->id));
		self::assertSame([0], $this->versions($other->id));
		self::assertSame(['duplicate', $other->id], $this->statusOf($this->userMayUpload1, $response->json('expected_id')));
		self::assertSame([$album->id], DB::table('photo_album')->where('photo_id', '=', $other->id)->pluck('album_id')->all());
	}

	/**
	 * A photo uploaded through `POST /api/v2/Photo`; its id is the upload's provisional id.
	 */
	private function uploadPhoto(User $user, ?string $album_id, string $sample, string $name): Photo
	{
		$response = $this->actingAs($user)->upload('Photo', filename: $sample, album_id: $album_id, file_name: $name);
		$this->assertCreated($response);

		return Photo::query()->findOrFail($response->json('expected_id'));
	}

	/**
	 * @return array{0:string,1:string|null} status and photo id recorded for an upload
	 */
	private function statusOf(User $user, string $expected_id): array
	{
		$response = $this->actingAs($user)->getJsonWithData('Photo::uploadStatus', ['photo_ids' => [$expected_id]]);
		$this->assertOk($response);

		return [$response->json('0.status'), $response->json('0.photo_id')];
	}

	/**
	 * @return int[]
	 */
	private function versions(string $photo_id): array
	{
		return SizeVariant::allVersions()->where('photo_id', '=', $photo_id)->distinct()->orderBy('version')->pluck('version')->map(fn ($v): int => (int) $v)->all();
	}

	/**
	 * A photo of `album1`, which `userMayUpload1` owns and shares with
	 * `userMayUpload2` with the edit right.
	 */
	private function sharedPhoto(): string
	{
		return Photo::factory()->owned_by($this->userMayUpload1)->in($this->album1)->create()->id;
	}

	/**
	 * One chunk sent to `POST /api/v2/Photo::version`.
	 */
	private function uploadVersion(?User $user, string $photo_id, string $sample = TestConstants::SAMPLE_FILE_TRAIN_IMAGE, string $name = 'edit-final.jpg'): TestResponse
	{
		if ($user !== null) {
			$this->actingAs($user);
		}

		return $this->upload('Photo::version', data: [
			'photo_id' => $photo_id,
			'file' => static::createUploadedFile($sample),
			'file_last_modified_time' => 1678824303000,
			'file_name' => $name,
			'uuid_name' => '',
			'extension' => '',
			'chunk_number' => 1,
			'total_chunks' => 1,
		]);
	}
}
