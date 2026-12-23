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

use App\Actions\Photo\LiveVideo;
use App\Actions\Photo\PhotoFileLock;
use App\Actions\Photo\Pipes\Version\AbstractVersionPipe;
use App\Actions\Photo\Pipes\Version\CreateVersionSizeVariants;
use App\Actions\Photo\Versions\ForgetImageData;
use App\Actions\Photo\XmpData\SaveLightroomEdit;
use App\Contracts\Models\SizeVariantFactory;
use App\DTO\PhotoCreate\VersionDTO;
use App\Enum\SizeVariantType;
use App\Enum\StorageDiskType;
use App\Enum\XmpReadFailure;
use App\Events\PhotoPersonsChanged;
use App\Events\PhotoSaved;
use App\Events\PhotoVersionChanged;
use App\Exceptions\MediaFileOperationException;
use App\Image\SizeVariantDefaultFactory;
use App\Image\SizeVariantDimensionHelpers;
use App\Models\Album;
use App\Models\Configs;
use App\Models\Face;
use App\Models\Person;
use App\Models\Photo;
use App\Models\SizeVariant;
use App\Models\User;
use App\Services\Cache\SharedCacheStore;
use App\Services\GpsModification;
use App\Services\UploadStatusStore;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Constants\TestConstants;
use Tests\Feature_v2\Base\BaseApiWithDataTest;
use Tests\Traits\RequireSE;

/**
 * Feature 134 (FR-134-02 … 05, FR-134-08, FR-134-10 … 13): an upload into an
 * album holding a photo of the same name becomes a new version of it.
 */
class PhotoVersionUploadTest extends BaseApiWithDataTest
{
	use RequireSE;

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

	/** S-134-01 */
	public function testWithTheSettingOffASecondPhotoIsMade(): void
	{
		Configs::set('photo_versioning_enabled', '0');
		$this->uploadAs($this->userMayUpload1, TestConstants::SAMPLE_FILE_MONGOLIA_IMAGE, 'IMG_1.jpeg');
		$this->uploadAs($this->userMayUpload1, TestConstants::SAMPLE_FILE_TRAIN_IMAGE, 'IMG_1.jpg');

		self::assertCount(2, $this->photoIds());
	}

	/** S-134-02 */
	public function testANewVersionKeepsThePhotoAndItsPreviousVariants(): void
	{
		$photo = $this->firstPhoto();
		$before = $this->variants($photo->id, 0);

		$this->uploadAs($this->userMayUpload1, TestConstants::SAMPLE_FILE_TRAIN_IMAGE, 'IMG_1.jpg');

		self::assertSame([$photo->id], $this->photoIds());
		// The previous variants keep their rows and paths, one version up.
		self::assertSame($before, $this->variants($photo->id, 1));
		$current = $this->variants($photo->id, 0);
		self::assertNotEmpty($current);
		self::assertSame([], array_intersect(array_values($current), array_values($before)), 'new paths');
		foreach ([...array_values($before), ...array_values($current)] as $path) {
			self::assertTrue(Storage::disk('images')->exists($path), $path);
		}
		$original = SizeVariant::query()->where('photo_id', '=', $photo->id)->where('type', '=', SizeVariantType::ORIGINAL)->firstOrFail();
		self::assertSame([4032, 3024], [$original->width, $original->height]);
	}

	/** S-134-03 */
	public function testAThirdUploadGivesThreeVersions(): void
	{
		$photo = $this->firstPhoto();
		$this->uploadAs($this->userMayUpload1, TestConstants::SAMPLE_FILE_TRAIN_IMAGE, 'IMG_1.jpg');
		$this->uploadAs($this->userMayUpload1, TestConstants::SAMPLE_FILE_NIGHT_IMAGE, 'IMG_1.jpg');

		self::assertSame([$photo->id], $this->photoIds());
		self::assertSame([0, 1, 2], $this->versions($photo->id));
	}

	/** S-134-04 */
	public function testTheSameFileAgainIsADuplicate(): void
	{
		$photo = $this->firstPhoto();
		$this->uploadAs($this->userMayUpload1, TestConstants::SAMPLE_FILE_MONGOLIA_IMAGE, 'IMG_1.jpeg');

		self::assertSame([$photo->id], $this->photoIds());
		self::assertSame([0], $this->versions($photo->id));
	}

	/**
	 * S-134-40 (N6, Q-134-23 A, replacing Q-134-18 B): the file of an older version is a duplicate of
	 * its photo, so uploading it again under the same name makes no version and stores nothing.
	 */
	public function testTheFileOfAnOlderVersionIsADuplicate(): void
	{
		$photo = $this->firstPhoto();
		$this->uploadAs($this->userMayUpload1, TestConstants::SAMPLE_FILE_TRAIN_IMAGE, 'IMG_1.jpg');
		$this->uploadAs($this->userMayUpload1, TestConstants::SAMPLE_FILE_MONGOLIA_IMAGE, 'IMG_1.jpeg');

		self::assertSame([$photo->id], $this->photoIds());
		self::assertSame([0, 1], $this->versions($photo->id));
		$original = SizeVariant::query()->where('photo_id', '=', $photo->id)->where('type', '=', SizeVariantType::ORIGINAL)->firstOrFail();
		self::assertSame([4032, 3024], [$original->width, $original->height], 'the train stays current');
	}

	/** S-134-07 */
	public function testAVideoOfTheSameNameIsANewPhoto(): void
	{
		$this->firstPhoto();
		$this->uploadAs($this->userMayUpload1, TestConstants::SAMPLE_FILE_TRAIN_VIDEO, 'IMG_1.mov');

		self::assertCount(2, $this->photoIds());
	}

	/** S-134-14 */
	public function testAnAdminCreatesAVersionInAnotherUsersAlbum(): void
	{
		$photo = $this->firstPhoto();
		$this->uploadAs($this->admin, TestConstants::SAMPLE_FILE_TRAIN_IMAGE, 'IMG_1.jpg');

		self::assertSame([$photo->id], $this->photoIds());
		self::assertSame([0, 1], $this->versions($photo->id));
		self::assertSame($this->userMayUpload1->id, Photo::query()->findOrFail($photo->id)->owner_id);
	}

	/** S-134-02, FR-134-09 */
	public function testTheUploadIsReportedAsVersioned(): void
	{
		$photo = $this->firstPhoto();

		$response = $this->actingAs($this->userMayUpload1)->upload('Photo', filename: TestConstants::SAMPLE_FILE_TRAIN_IMAGE, album_id: $this->album->id, file_name: 'IMG_1.jpg');
		$this->assertCreated($response);
		$expected_id = $response->json('expected_id');
		self::assertIsString($expected_id);

		$status = $this->actingAs($this->userMayUpload1)->getJsonWithData('Photo::uploadStatus', ['photo_ids' => [$expected_id]]);
		$this->assertOk($status);
		self::assertSame('versioned', $status->json('0.status'));
		self::assertSame($photo->id, $status->json('0.photo_id'));
		// Q-134-12 A: on a `sync` queue the last chunk's answer carries the outcome too.
		self::assertSame('versioned', $response->json('status'));
	}

	/** S-134-32 (FR-134-09, Q-134-12 A): a new photo is answered `completed` on its last chunk. */
	public function testANewPhotoIsAnsweredCompletedOnItsLastChunk(): void
	{
		$response = $this->actingAs($this->userMayUpload1)->upload('Photo', filename: TestConstants::SAMPLE_FILE_MONGOLIA_IMAGE, album_id: $this->album->id, file_name: 'IMG_1.jpeg');

		$this->assertCreated($response);
		self::assertSame('completed', $response->json('status'));
	}

	/** S-134-32: on another queue the outcome is not known when the last chunk is answered. */
	public function testAnotherQueueAnswersNoOutcome(): void
	{
		config(['queue.default' => 'database']);
		Queue::fake();

		$response = $this->actingAs($this->userMayUpload1)->upload('Photo', filename: TestConstants::SAMPLE_FILE_MONGOLIA_IMAGE, album_id: $this->album->id, file_name: 'IMG_1.jpeg');

		$this->assertCreated($response);
		self::assertSame('ready', $response->json('stage'));
		self::assertNull($response->json('status'));
	}

	/**
	 * S-134-70 (FR-134-09): on a `sync` queue the job has run when the last
	 * chunk is answered; an outcome that cannot be read does not fail it.
	 */
	public function testAnOutcomeThatCannotBeReadDoesNotFailTheUpload(): void
	{
		$this->app->instance(UploadStatusStore::class, new class(resolve(SharedCacheStore::class)) extends UploadStatusStore {
			public function many(array $provisional_ids): array
			{
				throw new \RuntimeException('cache store unavailable');
			}
		});

		$response = $this->actingAs($this->userMayUpload1)->upload('Photo', filename: TestConstants::SAMPLE_FILE_MONGOLIA_IMAGE, album_id: $this->album->id, file_name: 'IMG_1.jpeg');

		$this->assertCreated($response);
		self::assertSame('done', $response->json('stage'));
		self::assertNull($response->json('status'));
		self::assertCount(1, $this->photoIds());
	}

	/**
	 * S-134-71 (FR-134-13): `PhotoSaved` reaches the regular albums only. The
	 * smart and tag album listings are told too, and the person albums of the
	 * faces the switch deleted.
	 */
	public function testTheListingsBeyondTheAlbumsAreToldOfTheNewVersion(): void
	{
		$photo = $this->firstPhoto();
		$person = Person::factory()->create();
		Face::factory()->for_photo($photo)->for_person($person)->create();
		Event::fake([PhotoVersionChanged::class, PhotoPersonsChanged::class]);

		$this->uploadAs($this->userMayUpload1, TestConstants::SAMPLE_FILE_TRAIN_IMAGE, 'IMG_1.jpg');

		self::assertSame([0, 1], $this->versions($photo->id));
		Event::assertDispatched(PhotoVersionChanged::class, fn (PhotoVersionChanged $event): bool => $event->photo_ids === [$photo->id]);
		Event::assertDispatched(PhotoPersonsChanged::class, fn (PhotoPersonsChanged $event): bool => $event->photo_ids === [$photo->id] && $event->person_ids === [$person->id]);
	}

	/** S-134-71 (FR-134-13) */
	public function testTheListingsBeyondTheAlbumsAreToldOfARestore(): void
	{
		$photo = $this->firstPhoto();
		$this->uploadAs($this->userMayUpload1, TestConstants::SAMPLE_FILE_TRAIN_IMAGE, 'IMG_1.jpg');
		$person = Person::factory()->create();
		Face::factory()->for_photo($photo)->for_person($person)->create();
		Event::fake([PhotoVersionChanged::class, PhotoPersonsChanged::class]);

		$response = $this->actingAs($this->userMayUpload1)->postJson('Photo::restoreVersion', ['photo_id' => $photo->id, 'size_variant_id' => $this->originalId($photo->id, 1), 'from_id' => $this->album->id]);

		self::assertContains($response->getStatusCode(), [200, 201]);
		Event::assertDispatched(PhotoVersionChanged::class, fn (PhotoVersionChanged $event): bool => $event->photo_ids === [$photo->id]);
		Event::assertDispatched(PhotoPersonsChanged::class, fn (PhotoPersonsChanged $event): bool => $event->photo_ids === [$photo->id] && $event->person_ids === [$person->id]);
	}

	/** S-134-71 (FR-134-13): no face of a person on the replaced image, no person album to tell. */
	public function testAVersionOfAPhotoWithoutPersonsNamesNone(): void
	{
		$photo = $this->firstPhoto();
		Face::factory()->for_photo($photo)->create();
		Event::fake([PhotoVersionChanged::class, PhotoPersonsChanged::class]);

		$this->uploadAs($this->userMayUpload1, TestConstants::SAMPLE_FILE_TRAIN_IMAGE, 'IMG_1.jpg');

		Event::assertDispatched(PhotoVersionChanged::class);
		Event::assertNotDispatched(PhotoPersonsChanged::class);
	}

	/** FR-134-13 */
	public function testTheAlbumsAreToldOfTheNewVersion(): void
	{
		$photo = $this->firstPhoto();
		$previous_taken_key = $photo->taken_key;
		Event::fake([PhotoSaved::class]);

		$this->uploadAs($this->userMayUpload1, TestConstants::SAMPLE_FILE_TRAIN_IMAGE, 'IMG_1.jpg');

		Event::assertDispatched(PhotoSaved::class, fn (PhotoSaved $event): bool => $event->photo_ids === [$photo->id] &&
			($event->previous_dates[$photo->id]['taken_key'] ?? null) === $previous_taken_key);
		self::assertNotSame($previous_taken_key, Photo::query()->findOrFail($photo->id)->taken_key);
	}

	/**
	 * S-134-26, S-134-55: the version is named by its original's id, read
	 * while it was version 1; a newer upload makes it version 2 before the
	 * restore, which still makes it current.
	 */
	public function testMakingAnOlderVersionCurrentDescribesItAgain(): void
	{
		$photo = $this->firstPhoto();
		$mongolia = $this->variants($photo->id, 0);
		$this->uploadAs($this->userMayUpload1, TestConstants::SAMPLE_FILE_TRAIN_IMAGE, 'IMG_1.jpg');
		$train = $this->variants($photo->id, 0);
		self::assertSame('Apple', Photo::query()->findOrFail($photo->id)->make);
		$chosen = $this->originalId($photo->id, 1);
		$this->uploadAs($this->userMayUpload1, TestConstants::SAMPLE_FILE_NIGHT_IMAGE, 'IMG_1.jpg');
		$night = $this->variants($photo->id, 0);

		$response = $this->actingAs($this->userMayUpload1)->postJson('Photo::restoreVersion', ['photo_id' => $photo->id, 'size_variant_id' => $chosen, 'from_id' => $this->album->id]);
		self::assertContains($response->getStatusCode(), [200, 201]);
		self::assertSame($photo->id, $response->json('id'));

		self::assertSame($mongolia, $this->variants($photo->id, 0));
		self::assertSame($night, $this->variants($photo->id, 1));
		self::assertSame($train, $this->variants($photo->id, 2));
		$restored = Photo::query()->findOrFail($photo->id);
		self::assertSame('NIKON CORPORATION', $restored->make);
		self::assertSame(\Safe\sha1_file(base_path(TestConstants::SAMPLE_FILE_MONGOLIA_IMAGE)), $restored->checksum);
	}

	/** S-134-10 */
	public function testAFailedVersionLeavesThePhotoAsItWas(): void
	{
		$photo = $this->firstPhoto();
		$before = $this->variants($photo->id, 0);
		$checksum = $photo->checksum;
		$this->app->bind(CreateVersionSizeVariants::class, fn () => new class() extends AbstractVersionPipe {
			protected function execute(VersionDTO $state, \Closure $next): VersionDTO
			{
				throw new MediaFileOperationException('size variants failed on purpose');
			}

			protected function getSpanName(): string
			{
				return 'test.failing_size_variants';
			}
		});

		$this->uploadAs($this->userMayUpload1, TestConstants::SAMPLE_FILE_TRAIN_IMAGE, 'IMG_1.jpg', expect_created: false);
		$this->app->terminate();

		self::assertSame([$photo->id], $this->photoIds());
		self::assertSame([0], $this->versions($photo->id));
		self::assertSame($before, $this->variants($photo->id, 0));
		self::assertSame($checksum, Photo::query()->findOrFail($photo->id)->checksum);
		foreach ($before as $path) {
			self::assertTrue(Storage::disk('images')->exists($path), $path);
		}
	}

	/**
	 * S-134-10, S-134-56: the current variants are read again inside the
	 * switch; when that read fails, the switch is undone with it, so the
	 * cleanup of the failed upload never deletes a file that became current.
	 */
	public function testAFailedReloadAfterTheSwitchLeavesThePhotoAsItWas(): void
	{
		$photo = $this->firstPhoto();
		$before = $this->variants($photo->id, 0);
		$checksum = $photo->checksum;
		$failed = false;
		// Thrown once, when the new original is first read as current.
		$previous_original = $before[SizeVariantType::ORIGINAL->value];
		Event::listen('eloquent.retrieved: ' . SizeVariant::class, function (SizeVariant $variant) use ($previous_original, &$failed): void {
			// Raw attributes: some reads select a few columns only.
			$row = $variant->getAttributes();
			if (!$failed && ($row['type'] ?? null) === SizeVariantType::ORIGINAL->value && ($row['version'] ?? null) === SizeVariant::CURRENT_VERSION && ($row['short_path'] ?? $previous_original) !== $previous_original) {
				$failed = true;
				throw new MediaFileOperationException('reload failed on purpose');
			}
		});

		$this->uploadAs($this->userMayUpload1, TestConstants::SAMPLE_FILE_TRAIN_IMAGE, 'IMG_1.jpg', expect_created: false);
		$this->app->terminate();

		self::assertTrue($failed);
		self::assertSame([0], $this->versions($photo->id));
		self::assertSame($before, $this->variants($photo->id, 0));
		self::assertSame($checksum, Photo::query()->findOrFail($photo->id)->checksum);
		foreach ($before as $path) {
			self::assertTrue(Storage::disk('images')->exists($path), $path);
		}
	}

	/**
	 * S-134-65: the generation step reports a failing size and goes on, which
	 * keeps a new photo; a version never becomes current without its sizes,
	 * and the size written before the failure goes with the pending set.
	 */
	public function testAVersionWhoseSizesFailLeavesThePhotoAsItWas(): void
	{
		$photo = $this->firstPhoto();
		$before = $this->variants($photo->id, 0);
		$checksum = $photo->checksum;
		$written = $this->bindFailingSizeVariantFactory();

		$this->uploadAs($this->userMayUpload1, TestConstants::SAMPLE_FILE_TRAIN_IMAGE, 'IMG_1.jpg', expect_created: false);
		$this->app->terminate();

		self::assertSame([$photo->id], $this->photoIds());
		self::assertSame([0], $this->versions($photo->id));
		self::assertSame($before, $this->variants($photo->id, 0));
		self::assertSame($checksum, Photo::query()->findOrFail($photo->id)->checksum);
		foreach ($before as $path) {
			self::assertTrue(Storage::disk('images')->exists($path), $path);
		}
		self::assertCount(1, $written);
		self::assertFalse(Storage::disk('images')->exists($written[0]), $written[0]);
	}

	/** S-134-65: the same failure on a new photo still creates it, with its original. */
	public function testANewPhotoWhoseSizesFailIsStillCreated(): void
	{
		$this->bindFailingSizeVariantFactory();

		$this->uploadAs($this->userMayUpload1, TestConstants::SAMPLE_FILE_MONGOLIA_IMAGE, 'IMG_1.jpeg');

		$ids = $this->photoIds();
		self::assertCount(1, $ids);
		self::assertArrayHasKey(SizeVariantType::ORIGINAL->value, $this->variants($ids[0], 0));
	}

	/**
	 * Binds a size variant factory that writes the thumb, then throws.
	 *
	 * @return \ArrayObject<int,string> the short path of the thumb written
	 */
	private function bindFailingSizeVariantFactory(): \ArrayObject
	{
		$written = new \ArrayObject();
		$this->app->bind(SizeVariantFactory::class, fn () => new class(resolve(SizeVariantDimensionHelpers::class), $written) extends SizeVariantDefaultFactory {
			/** @param \ArrayObject<int,string> $written */
			public function __construct(SizeVariantDimensionHelpers $helpers, private \ArrayObject $written)
			{
				parent::__construct($helpers);
			}

			public function createSizeVariants(): Collection
			{
				$thumb = $this->createSizeVariantCond(SizeVariantType::THUMB);
				$this->written->append($thumb->short_path);
				throw new MediaFileOperationException('size variants failed on purpose');
			}
		});

		return $written;
	}

	/**
	 * S-134-58: the previous image's faces, NSFW findings and palette go, and
	 * the Lightroom edit is written, while the photo's files are locked, on a
	 * new version and on a restore: a later switch cannot run in between and
	 * have its own data deleted or overwritten.
	 */
	public function testTheCleanupAndTheLightroomEditRunUnderTheFileLock(): void
	{
		$photo = $this->firstPhoto();
		$locked = new \ArrayObject();
		$this->app->bind(ForgetImageData::class, fn () => new class($locked) extends ForgetImageData {
			/** @param \ArrayObject<int,string> $locked */
			public function __construct(private \ArrayObject $locked)
			{
			}

			public function do(Photo $photo): array
			{
				$this->locked[] = 'forget:' . (PhotoVersionUploadTest::isFileLocked($photo->id) ? 'locked' : 'free');

				return parent::do($photo);
			}
		});
		$this->app->bind(SaveLightroomEdit::class, fn () => new class($locked) extends SaveLightroomEdit {
			/** @param \ArrayObject<int,string> $locked */
			public function __construct(private \ArrayObject $locked)
			{
			}

			public function do(Photo $photo, ?array $settings, ?XmpReadFailure $failure = null): bool
			{
				$this->locked[] = 'lightroom:' . (PhotoVersionUploadTest::isFileLocked($photo->id) ? 'locked' : 'free');

				return parent::do($photo, $settings, $failure);
			}
		});

		$this->uploadAs($this->userMayUpload1, TestConstants::SAMPLE_FILE_TRAIN_IMAGE, 'IMG_1.jpg');
		self::assertSame(['forget:locked', 'lightroom:locked'], $locked->getArrayCopy());

		$locked->exchangeArray([]);
		$response = $this->actingAs($this->userMayUpload1)->postJson('Photo::restoreVersion', ['photo_id' => $photo->id, 'size_variant_id' => $this->originalId($photo->id, 1), 'from_id' => $this->album->id]);
		self::assertContains($response->getStatusCode(), [200, 201]);
		self::assertSame(['forget:locked', 'lightroom:locked'], $locked->getArrayCopy());
	}

	/**
	 * Whether another writer holds the photo's file lock: taking it fails.
	 */
	public static function isFileLocked(string $photo_id): bool
	{
		$lock = Cache::lock(PhotoFileLock::key($photo_id), 1);
		if (!$lock->get()) {
			return true;
		}
		$lock->release();

		return false;
	}

	/** S-134-22 */
	public function testRotatingReplacesTheCurrentVersionOnly(): void
	{
		Configs::set('editor_enabled', '1');
		$photo = $this->firstPhoto();
		$this->uploadAs($this->userMayUpload1, TestConstants::SAMPLE_FILE_TRAIN_IMAGE, 'IMG_1.jpg');
		$older = $this->variants($photo->id, 1);
		$current = $this->variants($photo->id, 0);

		$response = $this->actingAs($this->userMayUpload1)->postJson('Photo::rotate', ['photo_id' => $photo->id, 'direction' => 1, 'from_id' => $this->album->id]);
		$this->assertCreated($response);

		self::assertSame($older, $this->variants($photo->id, 1));
		self::assertNotSame($current, $this->variants($photo->id, 0));
		self::assertSame([0, 1], $this->versions($photo->id));
	}

	/** S-134-29 */
	public function testAPhotoWhoseFilesAreBusyGetsNoVersion(): void
	{
		$photo = $this->firstPhoto();
		$this->app->instance(PhotoFileLock::class, new PhotoFileLock(0));
		$lock = Cache::lock(PhotoFileLock::key($photo->id), 60);
		self::assertTrue($lock->get());

		try {
			$this->uploadAs($this->userMayUpload1, TestConstants::SAMPLE_FILE_TRAIN_IMAGE, 'IMG_1.jpg', expect_created: false);
		} finally {
			$lock->release();
		}

		self::assertSame([$photo->id], $this->photoIds());
		self::assertSame([0], $this->versions($photo->id));
	}

	/** S-134-30 */
	public function testLeftoverPendingRowsAreRemoved(): void
	{
		$photo = $this->firstPhoto();
		$leftover = SizeVariant::factory()->for_photo($photo)->type(SizeVariantType::ORIGINAL)->version(SizeVariant::PENDING_VERSION)->create();

		$this->uploadAs($this->userMayUpload1, TestConstants::SAMPLE_FILE_TRAIN_IMAGE, 'IMG_1.jpg');

		self::assertNull(SizeVariant::allVersions()->find($leftover->id));
		self::assertSame([0, 1], $this->versions($photo->id));
	}

	/** Feature 137, FR-137-08, S-137-08 (Q-137-01 A): the live video stays at version 0 through a restore and a version delete. */
	public function testTheLiveVideoStaysCurrentThroughARestoreAndAVersionDelete(): void
	{
		$photo = $this->firstPhoto();
		$live = resolve(LiveVideo::class)->attach($photo, 'live/kept.mov', StorageDiskType::LOCAL, 1000, str_repeat('a', 40));
		$this->uploadAs($this->userMayUpload1, TestConstants::SAMPLE_FILE_TRAIN_IMAGE, 'IMG_1.jpg');
		$rows = fn (): array => DB::table('size_variants')->where('photo_id', '=', $photo->id)->where('type', '=', \App\Enum\SizeVariantType::LIVE->value)->get(['id', 'version'])->map(fn (object $row): array => [(int) $row->id, (int) $row->version])->all();
		self::assertSame([[$live->id, 0]], $rows());

		$response = $this->actingAs($this->userMayUpload1)->postJson('Photo::restoreVersion', ['photo_id' => $photo->id, 'size_variant_id' => $this->originalId($photo->id, 1), 'from_id' => $this->album->id]);
		self::assertContains($response->getStatusCode(), [200, 201]);
		self::assertSame([[$live->id, 0]], $rows());

		$this->assertNoContent($this->actingAs($this->userMayUpload1)->deleteJson('Photo::version', ['photo_id' => $photo->id, 'size_variant_id' => $this->originalId($photo->id, 1)]));
		self::assertSame([[$live->id, 0]], $rows());
		self::assertSame(str_repeat('a', 40), DB::table('photo_version_checksums')->where('size_variant_id', '=', $live->id)->value('checksum'));
	}

	/** S-134-17, S-134-18 */
	public function testTheFileFieldsAreRefreshedAndTheUserFieldsKept(): void
	{
		$photo = $this->firstPhoto();
		self::assertSame('NIKON D5000', $photo->model);
		$photo->description = 'my description';
		$photo->license = \App\Enum\LicenseType::CC0;
		$photo->save();
		$live = resolve(LiveVideo::class)->attach($photo, 'live/kept.mov', StorageDiskType::LOCAL, 1000, str_repeat('a', 40));
		$face = Face::factory()->for_photo($photo)->create();
		DB::table('nsfw_detections')->insert(['photo_id' => $photo->id, 'label' => 'x', 'confidence' => 0.9, 'bbox_x' => 0, 'bbox_y' => 0, 'bbox_width' => 1, 'bbox_height' => 1]);
		// The upload stored the (empty) edit of the first file; it gets one.
		DB::table('photo_lightroom_edits')->updateOrInsert(['photo_id' => $photo->id], ['settings' => '{"Exposure2012":"+0.5"}', 'created_at' => now(), 'updated_at' => now()]);

		$this->uploadAs($this->userMayUpload1, TestConstants::SAMPLE_FILE_TRAIN_IMAGE, 'IMG_1.jpg');

		$photo = Photo::query()->findOrFail($photo->id);
		self::assertSame('iPhone 6s', $photo->model);
		self::assertSame('Apple', $photo->make);
		self::assertSame('2021-04-10', $photo->taken_at?->format('Y-m-d'));
		self::assertSame('IMG_1.jpeg', $photo->title);
		self::assertSame('my description', $photo->description);
		self::assertSame(\App\Enum\LicenseType::CC0, $photo->license);
		// Feature 137, FR-137-08, S-137-08: the same row, still at version 0.
		self::assertSame([$live->id, 'live/kept.mov', 0], [$photo->size_variants->getLive()?->id, $photo->size_variants->getLive()?->short_path, $photo->size_variants->getLive()?->version]);
		self::assertNull(Face::query()->find($face->id));
		self::assertSame(0, DB::table('nsfw_detections')->where('photo_id', '=', $photo->id)->count());
		self::assertNull(DB::table('photo_lightroom_edits')->where('photo_id', '=', $photo->id)->value('settings'));
	}

	/**
	 * S-134-53 (FR-134-11, Feature 131): the position and its `initial_*` backup both come from the new
	 * version's file, so an edited position is replaced and no longer reads as edited; making the older
	 * version current again reads its file's position back into both.
	 */
	public function testTheFilePositionAndItsBackupComeFromTheNewVersion(): void
	{
		$this->uploadAs($this->userMayUpload1, TestConstants::SAMPLE_FILE_TRAIN_IMAGE, 'IMG_1.jpg');
		$photo = Photo::query()->findOrFail($this->photoIds()[0]);
		$train = [$photo->initial_latitude, $photo->initial_longitude, $photo->initial_altitude];
		// Edited from the form (Feature 131): the backup still holds the file's position.
		$photo->latitude = 10.5;
		$photo->longitude = 20.5;
		$photo->altitude = 30.0;
		$photo->save();
		self::assertTrue(GpsModification::isModified($photo));

		$this->uploadAs($this->userMayUpload1, TestConstants::SAMPLE_FILE_MONGOLIA_IMAGE, 'IMG_1.jpeg');

		$photo = Photo::query()->findOrFail($photo->id);
		self::assertEqualsWithDelta(46.898392, $photo->latitude, 0.000001);
		self::assertEqualsWithDelta(46.898392, $photo->initial_latitude, 0.000001);
		self::assertSame([$photo->latitude, $photo->longitude, $photo->altitude], [$photo->initial_latitude, $photo->initial_longitude, $photo->initial_altitude]);
		self::assertFalse(GpsModification::isModified($photo));

		$response = $this->actingAs($this->userMayUpload1)->postJson('Photo::restoreVersion', ['photo_id' => $photo->id, 'size_variant_id' => $this->originalId($photo->id, 1), 'from_id' => $this->album->id]);
		self::assertContains($response->getStatusCode(), [200, 201]);

		$photo = Photo::query()->findOrFail($photo->id);
		self::assertSame($train, [$photo->initial_latitude, $photo->initial_longitude, $photo->initial_altitude]);
		self::assertSame($train, [$photo->latitude, $photo->longitude, $photo->altitude]);
	}

	/**
	 * Uploads the first photo, `IMG_1.jpeg`, into the album.
	 */
	private function firstPhoto(): Photo
	{
		$this->uploadAs($this->userMayUpload1, TestConstants::SAMPLE_FILE_MONGOLIA_IMAGE, 'IMG_1.jpeg');
		$ids = $this->photoIds();
		self::assertCount(1, $ids);
		$photo = Photo::query()->findOrFail($ids[0]);
		// A web upload keeps the extension in the title; versions match without it.
		self::assertSame('IMG_1.jpeg', $photo->title);

		return $photo;
	}

	private function uploadAs(User $user, string $sample, string $name, bool $expect_created = true): void
	{
		$response = $this->actingAs($user)->upload('Photo', filename: $sample, album_id: $this->album->id, file_name: $name);
		if ($expect_created) {
			$this->assertCreated($response);
		}
	}

	/**
	 * @return string[]
	 */
	private function photoIds(): array
	{
		return DB::table('photo_album')->where('album_id', '=', $this->album->id)->orderBy('photo_id')->pluck('photo_id')->all();
	}

	/**
	 * @return int[]
	 */
	private function versions(string $photo_id): array
	{
		return SizeVariant::allVersions()->where('photo_id', '=', $photo_id)->distinct()->orderBy('version')->pluck('version')->map(fn ($v): int => (int) $v)->all();
	}

	private function originalId(string $photo_id, int $version): int
	{
		return SizeVariant::allVersions()
			->where('photo_id', '=', $photo_id)
			->where('version', '=', $version)
			->where('type', '=', SizeVariantType::ORIGINAL)
			->firstOrFail()
			->id;
	}

	/**
	 * @return array<int,string> type → short path of the file-backed variants of a version
	 */
	private function variants(string $photo_id, int $version): array
	{
		return SizeVariant::allVersions()
			->where('photo_id', '=', $photo_id)
			->where('version', '=', $version)
			->where('type', '<>', SizeVariantType::PLACEHOLDER)
			->orderBy('type')
			->get()
			->mapWithKeys(fn (SizeVariant $v): array => [$v->type->value => $v->short_path])
			->all();
	}
}
