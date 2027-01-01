<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2027 LycheeOrg.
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
use App\Actions\Photo\Pipes\Shared\Save;
use App\Actions\Photo\Pipes\VideoPartner\PlaceVideo;
use App\Enum\ModerationEvent;
use App\Enum\ModerationSource;
use App\Enum\SizeVariantType;
use App\Enum\UserUploadTrustLevel;
use App\Exceptions\MediaFileOperationException;
use App\Exceptions\ModelDBException;
use App\Jobs\DispatchFaceScanJob;
use App\Jobs\DispatchNsfwScanJob;
use App\Jobs\RecomputeAlbumSizeJob;
use App\Jobs\RecomputeAlbumStatsJob;
use App\Models\Configs;
use App\Models\Photo;
use App\Notifications\PhotoAdded;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Mockery\MockInterface;
use Tests\Constants\TestConstants;
use Tests\Feature_v2\Base\BaseApiWithDataTest;

class PhotoAddTest extends BaseApiWithDataTest
{
	public function testAddPhotoUnauthorizedForbidden(): void
	{
		$response = $this->upload(uri: 'Photo', data: []);
		$this->assertUnprocessable($response);

		$response = $this->upload('Photo', filename: TestConstants::SAMPLE_FILE_NIGHT_IMAGE);
		$this->assertUnauthorized($response);

		$response = $this->actingAs($this->userNoUpload)->upload('Photo', TestConstants::SAMPLE_FILE_NIGHT_IMAGE);
		$this->assertForbidden($response);
	}

	public function testAddPhotoAuthorizedOwner(): void
	{
		$this->catchFailureSilence = [];
		$response = $this->actingAs($this->admin)->upload('Photo', data: []);
		$this->assertUnprocessable($response);

		$response = $this->actingAs($this->userMayUpload1)->upload('Photo', filename: TestConstants::SAMPLE_FILE_NIGHT_IMAGE, album_id: $this->album3->id);
		$this->assertForbidden($response);

		$response = $this->actingAs($this->admin)->upload('Photo', filename: TestConstants::SAMPLE_FILE_NIGHT_IMAGE);
		$this->assertCreated($response);
		$this->catchFailureSilence = ["App\Exceptions\MediaFileOperationException"];

		// Check album metadata
		$response = $this->getJsonWithData('Album::head', ['album_id' => 'unsorted']);
		$this->assertOk($response);
		$response->assertJson([
			'config' => [
				'is_base_album' => false,
				'is_model_album' => false,
				'is_password_protected' => false,
				'is_search_accessible' => false,
			],
			'resource' => [
				'id' => 'unsorted',
				'title' => 'Unsorted',
			],
		]);

		// Check photos
		$response = $this->getJsonWithData('Album::photos', ['album_id' => 'unsorted']);
		$this->assertOk($response);
		$response->assertJson([
			'photos' => [
				[
					'title' => TestConstants::SAMPLE_FILE_NIGHT_IMAGE,
				],
			],
		]);
		$response = $this->deleteJson('Photo', ['photo_ids' => [$response->json('photos.0.id')], 'from_id' => 'unsorted']);
		$this->assertNoContent($response);

		$response = $this->getJsonWithData('Album::photos', ['album_id' => 'unsorted']);
		$this->assertOk($response);
		$response->assertJsonCount(1, 'photos');
	}

	public function testDuplicate(): void
	{
		$this->catchFailureSilence = [];
		$response = $this->actingAs($this->admin)->upload('Photo', filename: TestConstants::SAMPLE_FILE_NIGHT_IMAGE);
		$this->assertCreated($response);

		$response = $this->getJsonWithData('Album::photos', ['album_id' => 'unsorted']);
		$this->assertOk($response);

		$response = $this->actingAs($this->admin)->upload('Photo', filename: TestConstants::SAMPLE_FILE_NIGHT_IMAGE);
		$this->assertCreated($response);

		$response = $this->getJsonWithData('Album::photos', ['album_id' => 'unsorted']);
		$this->assertOk($response);
		$id1 = $response->json('photos.0.id');
		$id2 = $response->json('photos.1.id');

		self::assertNotEquals($id1, $id2);

		$response = $this->deleteJson('Photo', ['photo_ids' => [$id1, $id2], 'from_id' => 'unsorted']);
		$this->assertNoContent($response);

		$this->catchFailureSilence = ["App\Exceptions\MediaFileOperationException"];
	}

	public function testNotify(): void
	{
		$this->catchFailureSilence = [];
		$response = $this->actingAs($this->admin)->upload('Photo', filename: TestConstants::SAMPLE_FILE_NIGHT_IMAGE, album_id: $this->album3->id);
		$this->assertCreated($response);
		$this->catchFailureSilence = ["App\Exceptions\MediaFileOperationException"];
	}

	public function testAppleLivePhoto1(): void
	{
		$this->catchFailureSilence = [];
		$response = $this->actingAs($this->admin)->upload('Photo', filename: TestConstants::SAMPLE_FILE_TRAIN_IMAGE);
		$this->assertCreated($response);
		$response = $this->actingAs($this->admin)->upload('Photo', filename: TestConstants::SAMPLE_FILE_TRAIN_VIDEO);
		$this->assertCreated($response);

		$response = $this->getJsonWithData('Album::photos', ['album_id' => 'unsorted']);
		$this->assertOk($response);
		$photo = $response->json('photos.0');

		self::assertEquals('E905E6C6-C747-4805-942F-9904A0281F02', $photo['live_photo_content_id']);

		self::assertStringEndsWith('.mov', $photo['size_variants']['live']['url']);
		self::assertEquals(pathinfo($photo['size_variants']['live']['url'], PATHINFO_DIRNAME), pathinfo($photo['size_variants']['original']['url'], PATHINFO_DIRNAME));
		self::assertEquals(pathinfo($photo['size_variants']['live']['url'], PATHINFO_FILENAME), pathinfo($photo['size_variants']['original']['url'], PATHINFO_FILENAME));
	}

	/** Feature 137, S-137-01, S-137-04: the video is a size variant with its hash, and uploaded again it is a duplicate. */
	public function testTheLiveVideoIsASizeVariantAndADuplicateOfItsPhoto(): void
	{
		$this->catchFailureSilence = [];
		$this->assertCreated($this->actingAs($this->admin)->upload('Photo', filename: TestConstants::SAMPLE_FILE_TRAIN_IMAGE));
		$this->assertCreated($this->actingAs($this->admin)->upload('Photo', filename: TestConstants::SAMPLE_FILE_TRAIN_VIDEO));
		$photo_id = $this->getJsonWithData('Album::photos', ['album_id' => 'unsorted'])->json('photos.0.id');
		$video_hash = \Safe\sha1_file(base_path(TestConstants::SAMPLE_FILE_TRAIN_VIDEO));

		$live = DB::table('size_variants')->where('photo_id', '=', $photo_id)->where('type', '=', SizeVariantType::LIVE->value)->first();
		self::assertNotNull($live);
		self::assertSame([0, \Safe\filesize(base_path(TestConstants::SAMPLE_FILE_TRAIN_VIDEO))], [(int) $live->version, (int) $live->filesize]);
		$original = DB::table('size_variants')->where('photo_id', '=', $photo_id)->where('type', '=', SizeVariantType::ORIGINAL->value)->first();
		self::assertSame([(int) $original->width, (int) $original->height, $original->storage_disk], [(int) $live->width, (int) $live->height, $live->storage_disk]);
		self::assertSame($video_hash, DB::table('photo_version_checksums')->where('size_variant_id', '=', $live->id)->value('checksum'));
		self::assertFalse(Schema::hasColumn('photos', 'live_photo_short_path'));
		self::assertFalse(Schema::hasColumn('photos', 'live_photo_checksum'));

		$photo_count = DB::table('photos')->count();
		$this->assertCreated($this->actingAs($this->admin)->upload('Photo', filename: TestConstants::SAMPLE_FILE_TRAIN_VIDEO));

		self::assertSame($photo_count, DB::table('photos')->count(), 'the video is a duplicate of its photo');
		self::assertSame(1, DB::table('size_variants')->where('photo_id', '=', $photo_id)->where('type', '=', SizeVariantType::LIVE->value)->count());
	}

	/** Feature 137 (FR-137-13, S-137-02): the original row of the video photo becomes the live video of the still, where its file is. */
	public function testAppleLivePhoto2(): void
	{
		$this->catchFailureSilence = [];
		$existing_ids = DB::table('photos')->pluck('id')->all();
		$response = $this->actingAs($this->admin)->upload('Photo', filename: TestConstants::SAMPLE_FILE_TRAIN_VIDEO);
		$this->assertCreated($response);
		$video_id = DB::table('photos')->whereNotIn('id', $existing_ids)->sole()->id;
		$video_row = DB::table('size_variants')->where('photo_id', '=', $video_id)->where('type', '=', SizeVariantType::ORIGINAL->value)->sole();
		$video_hash = \Safe\sha1_file(base_path(TestConstants::SAMPLE_FILE_TRAIN_VIDEO));
		self::assertSame($video_hash, DB::table('photo_version_checksums')->where('size_variant_id', '=', $video_row->id)->value('checksum'));

		$response = $this->actingAs($this->admin)->upload('Photo', filename: TestConstants::SAMPLE_FILE_TRAIN_IMAGE);
		$this->assertCreated($response);

		$response = $this->getJsonWithData('Album::photos', ['album_id' => 'unsorted']);
		$this->assertOk($response);
		$photo = $response->json('photos.0');

		self::assertEquals('E905E6C6-C747-4805-942F-9904A0281F02', $photo['live_photo_content_id']);
		self::assertNotSame($video_id, $photo['id']);
		self::assertStringEndsWith('.mov', $photo['size_variants']['live']['url']);

		// The same row: its id, path, disk, size and hash row stay; it takes the still's dimensions.
		$live = DB::table('size_variants')->where('photo_id', '=', $photo['id'])->where('type', '=', SizeVariantType::LIVE->value)->sole();
		$original = DB::table('size_variants')->where('photo_id', '=', $photo['id'])->where('type', '=', SizeVariantType::ORIGINAL->value)->sole();
		self::assertSame(
			[$video_row->id, $video_row->short_path, $video_row->storage_disk, (int) $video_row->filesize, 0],
			[$live->id, $live->short_path, $live->storage_disk, (int) $live->filesize, (int) $live->version]
		);
		self::assertSame([(int) $original->width, (int) $original->height], [(int) $live->width, (int) $live->height]);
		self::assertSame([$video_hash], DB::table('photo_version_checksums')->where('size_variant_id', '=', $live->id)->pluck('checksum')->all());

		// The video photo is gone, the file it brought is not.
		self::assertSame(0, DB::table('photos')->where('id', '=', $video_id)->count());
		self::assertSame(0, DB::table('size_variants')->where('photo_id', '=', $video_id)->count());
		self::assertTrue(Storage::disk($live->storage_disk)->exists($live->short_path));
	}

	/** Feature 137 (FR-137-13, S-137-15): a still paired with a video uploaded before it is imported like any photo. */
	public function testAStillUploadedAfterItsVideoIsScannedHeldAndAnnounced(): void
	{
		$keys = ['ai_vision_enabled', 'ai_vision_nsfw_enabled', 'ai_vision_face_enabled', 'ai_vision_nsfw_monitor_hide_on_scan', 'new_photos_notification'];
		$saved = Configs::query()->whereIn('key', $keys)->pluck('value', 'key')->all();
		Queue::fake([DispatchNsfwScanJob::class, DispatchFaceScanJob::class]);
		Notification::fake();
		$this->catchFailureSilence = [];

		try {
			foreach ($keys as $key) {
				Configs::set($key, '1');
			}
			$this->admin->email = 'admin@example.com';
			$this->admin->save();
			$this->userMayUpload1->upload_trust_level = UserUploadTrustLevel::MONITOR;
			$this->userMayUpload1->save();

			$existing_ids = DB::table('photos')->pluck('id')->all();
			$this->assertCreated($this->actingAs($this->userMayUpload1)->upload('Photo', filename: TestConstants::SAMPLE_FILE_TRAIN_VIDEO, album_id: $this->album1->id));
			$video_id = DB::table('photos')->whereNotIn('id', $existing_ids)->sole()->id;
			$this->assertCreated($this->actingAs($this->userMayUpload1)->upload('Photo', filename: TestConstants::SAMPLE_FILE_TRAIN_IMAGE, album_id: $this->album1->id));
			$still = Photo::query()->whereNotIn('id', [...$existing_ids, $video_id])->sole();

			self::assertTrue($still->isLivePhoto());
			Queue::assertPushed(DispatchNsfwScanJob::class, fn (DispatchNsfwScanJob $job): bool => $job->photo_id === $still->id);
			Queue::assertPushed(DispatchFaceScanJob::class, fn (DispatchFaceScanJob $job): bool => $job->photo_id === $still->id);
			self::assertSame([false, UserUploadTrustLevel::MONITOR], [$still->is_validated, $still->upload_trust_level]);
			Notification::assertSentTo($this->admin, PhotoAdded::class, fn (PhotoAdded $sent, array $channels, object $to): bool => $sent->toArray($to)['id'] === $still->id);
		} finally {
			foreach ($saved as $key => $value) {
				Configs::set($key, $value);
			}
			$this->userMayUpload1->upload_trust_level = UserUploadTrustLevel::TRUSTED;
			$this->userMayUpload1->save();
		}
	}

	/** Feature 137 (FR-137-13, S-137-19): the album is computed again once the video has changed hands. */
	public function testAVideoHandedToItsStillCountsAsLiveVideoInTheAlbum(): void
	{
		$this->catchFailureSilence = [];
		$existing_ids = DB::table('photos')->pluck('id')->all();
		$this->assertCreated($this->actingAs($this->userMayUpload1)->upload('Photo', filename: TestConstants::SAMPLE_FILE_TRAIN_VIDEO, album_id: $this->album1->id));
		$video_id = DB::table('photos')->whereNotIn('id', $existing_ids)->sole()->id;
		$this->assertCreated($this->actingAs($this->userMayUpload1)->upload('Photo', filename: TestConstants::SAMPLE_FILE_TRAIN_IMAGE, album_id: $this->album1->id));
		$still_id = DB::table('photos')->whereNotIn('id', [...$existing_ids, $video_id])->sole()->id;

		// What the album holds now, by type: the only live video in it is the one just handed over.
		$stored = fn (SizeVariantType $type): int => intval(DB::table('size_variants')
			->join('photo_album', 'photo_album.photo_id', '=', 'size_variants.photo_id')
			->where('photo_album.album_id', '=', $this->album1->id)
			->where('size_variants.type', '=', $type->value)
			->where('size_variants.version', '=', 0)
			->sum('size_variants.filesize'));
		$live_size = intval(DB::table('size_variants')->where('photo_id', '=', $still_id)->where('type', '=', SizeVariantType::LIVE->value)->sole()->filesize);
		$sizes = DB::table('album_size_statistics')->where('album_id', '=', $this->album1->id)->sole();

		self::assertGreaterThan(0, $live_size);
		self::assertSame($live_size, $stored(SizeVariantType::LIVE));
		self::assertSame([$live_size, $stored(SizeVariantType::ORIGINAL)], [intval($sizes->size_live), intval($sizes->size_original)]);
	}

	/** Feature 137 (FR-137-05, S-137-21): a still uploaded into another user's album leaves the album owner's video alone. */
	public function testAStillOfAnotherUserDoesNotTakeTheVideo(): void
	{
		$this->catchFailureSilence = [];
		$existing_ids = DB::table('photos')->pluck('id')->all();
		$this->assertCreated($this->actingAs($this->userMayUpload1)->upload('Photo', filename: TestConstants::SAMPLE_FILE_TRAIN_VIDEO, album_id: $this->album1->id));
		$video_id = DB::table('photos')->whereNotIn('id', $existing_ids)->sole()->id;
		$video_row = DB::table('size_variants')->where('photo_id', '=', $video_id)->where('type', '=', SizeVariantType::ORIGINAL->value)->sole();

		// userMayUpload2 may only upload into album1 (perm1).
		$this->assertCreated($this->actingAs($this->userMayUpload2)->upload('Photo', filename: TestConstants::SAMPLE_FILE_TRAIN_IMAGE, album_id: $this->album1->id));
		$still_id = DB::table('photos')->whereNotIn('id', [...$existing_ids, $video_id])->sole()->id;

		self::assertSame(1, DB::table('photos')->where('id', '=', $video_id)->count(), 'the video photo stays');
		self::assertSame([$video_id, SizeVariantType::ORIGINAL->value], [DB::table('size_variants')->where('id', '=', $video_row->id)->value('photo_id'), (int) DB::table('size_variants')->where('id', '=', $video_row->id)->value('type')]);
		self::assertSame(0, DB::table('size_variants')->where('photo_id', '=', $still_id)->where('type', '=', SizeVariantType::LIVE->value)->count(), 'the still has no live video');
	}

	/** Feature 137 (FR-137-04, S-137-26): a video uploaded after its still that cannot be placed fails alone; the still stays as it was. */
	public function testAFailedVideoAfterItsStillKeepsTheStill(): void
	{
		$this->catchFailureSilence = [MediaFileOperationException::class];
		$existing_ids = DB::table('photos')->pluck('id')->all();
		$this->assertCreated($this->actingAs($this->admin)->upload('Photo', filename: TestConstants::SAMPLE_FILE_TRAIN_IMAGE));
		$still_id = DB::table('photos')->whereNotIn('id', $existing_ids)->sole()->id;
		$variant_ids = DB::table('size_variants')->where('photo_id', '=', $still_id)->orderBy('id')->pluck('id')->all();

		$this->mock(PlaceVideo::class, fn (MockInterface $mock) => $mock->shouldReceive('handle')->once()->andThrow(new MediaFileOperationException('placement failed')));
		$response = $this->actingAs($this->admin)->upload('Photo', filename: TestConstants::SAMPLE_FILE_TRAIN_VIDEO);
		self::assertSame(500, $response->getStatusCode());

		self::assertSame([$still_id], DB::table('photos')->whereNotIn('id', $existing_ids)->pluck('id')->all(), 'the still is kept, no video photo is made');
		self::assertSame($variant_ids, DB::table('size_variants')->where('photo_id', '=', $still_id)->orderBy('id')->pluck('id')->all(), 'its variants are kept, no live video is added');
		// The placeholder is stored in its row, not as a file.
		foreach (DB::table('size_variants')->where('photo_id', '=', $still_id)->where('type', '!=', SizeVariantType::PLACEHOLDER->value)->get() as $variant) {
			self::assertTrue(Storage::disk($variant->storage_disk)->exists($variant->short_path), $variant->short_path);
		}
	}

	/** Feature 137 (FR-137-04, S-137-27): a failure after the video is attached rolls the attach and the hold back. */
	public function testAFailureAfterTheAttachLeavesTheStillAsItWas(): void
	{
		$this->catchFailureSilence = [ModelDBException::class];
		$this->asTrustLevel(UserUploadTrustLevel::CHECK, function (): void {
			$still_id = $this->approvedStill();
			$events = $this->heldEvents($still_id);

			$this->mock(Save::class, fn (MockInterface $mock) => $mock->shouldReceive('handle')->once()->andThrow(ModelDBException::create('photo', 'updating')));
			$response = $this->actingAs($this->userMayUpload1)->upload('Photo', filename: TestConstants::SAMPLE_FILE_TRAIN_VIDEO, album_id: $this->album1->id);
			self::assertSame(500, $response->getStatusCode());

			self::assertSame(0, DB::table('size_variants')->where('photo_id', '=', $still_id)->where('type', '=', SizeVariantType::LIVE->value)->count(), 'no live video');
			self::assertSame(0, DB::table('photo_version_checksums')->where('checksum', '=', \Safe\sha1_file(base_path(TestConstants::SAMPLE_FILE_TRAIN_VIDEO)))->count(), 'no hash of the video');
			self::assertTrue((bool) DB::table('photos')->where('id', '=', $still_id)->value('is_validated'), 'still approved');
			self::assertSame($events, $this->heldEvents($still_id), 'no event');
		});
	}

	/** Feature 137 (FR-137-05, S-137-25, Q-137-05 A): the video of a `check` user for their approved still is attached, and the still waits for approval again. */
	public function testAVideoOfACheckUserHoldsItsApprovedStill(): void
	{
		$this->catchFailureSilence = [];
		$this->asTrustLevel(UserUploadTrustLevel::CHECK, function (): void {
			$still_id = $this->approvedStill();
			$events = $this->heldEvents($still_id);

			$this->assertCreated($this->actingAs($this->userMayUpload1)->upload('Photo', filename: TestConstants::SAMPLE_FILE_TRAIN_VIDEO, album_id: $this->album1->id));

			self::assertSame(1, DB::table('size_variants')->where('photo_id', '=', $still_id)->where('type', '=', SizeVariantType::LIVE->value)->count(), 'the video is attached');
			self::assertFalse((bool) DB::table('photos')->where('id', '=', $still_id)->value('is_validated'), 'the still waits for approval');
			self::assertSame($events + 1, $this->heldEvents($still_id), 'one held event');
		});
	}

	/** Feature 137 (FR-137-05, S-137-25): a still that is already waiting keeps waiting, with no second event. */
	public function testAVideoOfACheckUserForAWaitingStillRecordsNoSecondHold(): void
	{
		$this->catchFailureSilence = [];
		$this->asTrustLevel(UserUploadTrustLevel::CHECK, function (): void {
			$existing_ids = DB::table('photos')->pluck('id')->all();
			$this->assertCreated($this->actingAs($this->userMayUpload1)->upload('Photo', filename: TestConstants::SAMPLE_FILE_TRAIN_IMAGE, album_id: $this->album1->id));
			$still_id = DB::table('photos')->whereNotIn('id', $existing_ids)->sole()->id;
			$events = $this->heldEvents($still_id);

			$this->assertCreated($this->actingAs($this->userMayUpload1)->upload('Photo', filename: TestConstants::SAMPLE_FILE_TRAIN_VIDEO, album_id: $this->album1->id));

			self::assertSame(1, DB::table('size_variants')->where('photo_id', '=', $still_id)->where('type', '=', SizeVariantType::LIVE->value)->count(), 'the video is attached');
			self::assertFalse((bool) DB::table('photos')->where('id', '=', $still_id)->value('is_validated'), 'the still still waits');
			self::assertSame($events, $this->heldEvents($still_id), 'no second event');
		});
	}

	/** Feature 137 (FR-137-05, S-137-25): a `monitor` upload holds nothing. */
	public function testAVideoOfAMonitorUserLeavesItsStillApproved(): void
	{
		$this->catchFailureSilence = [];
		$this->asTrustLevel(UserUploadTrustLevel::MONITOR, function (): void {
			$still_id = $this->approvedStill();
			$events = $this->heldEvents($still_id);

			$this->assertCreated($this->actingAs($this->userMayUpload1)->upload('Photo', filename: TestConstants::SAMPLE_FILE_TRAIN_VIDEO, album_id: $this->album1->id));

			self::assertSame(1, DB::table('size_variants')->where('photo_id', '=', $still_id)->where('type', '=', SizeVariantType::LIVE->value)->count(), 'the video is attached');
			self::assertTrue((bool) DB::table('photos')->where('id', '=', $still_id)->value('is_validated'), 'the still stays approved');
			self::assertSame($events, $this->heldEvents($still_id), 'no event');
		});
	}

	/** Feature 137 (FR-137-13, S-137-17): a failed hand-over leaves the video photo as it was and no still. */
	public function testAFailedHandOverKeepsTheVideoPhotoAndLeavesNoStill(): void
	{
		$this->catchFailureSilence = [\RuntimeException::class];
		$existing_ids = DB::table('photos')->pluck('id')->all();
		$this->assertCreated($this->actingAs($this->admin)->upload('Photo', filename: TestConstants::SAMPLE_FILE_TRAIN_VIDEO));
		$video_id = DB::table('photos')->whereNotIn('id', $existing_ids)->sole()->id;
		$video_row = DB::table('size_variants')->where('photo_id', '=', $video_id)->where('type', '=', SizeVariantType::ORIGINAL->value)->sole();

		$this->partialMock(LiveVideo::class, fn (MockInterface $mock) => $mock->shouldReceive('adopt')->once()->andThrow(new \RuntimeException('hand-over failed')));
		$response = $this->actingAs($this->admin)->upload('Photo', filename: TestConstants::SAMPLE_FILE_TRAIN_IMAGE);
		self::assertSame(500, $response->getStatusCode());

		$after = DB::table('size_variants')->where('id', '=', $video_row->id)->sole();
		self::assertSame([$video_id, SizeVariantType::ORIGINAL->value, $video_row->short_path], [$after->photo_id, (int) $after->type, $after->short_path]);
		self::assertTrue(Storage::disk($after->storage_disk)->exists($after->short_path));
		self::assertSame([$video_id], Photo::query()->whereNotIn('id', $existing_ids)->pluck('id')->all());
	}

	public function testGoogleMotionPicture(): void
	{
		$this->catchFailureSilence = [];
		$response = $this->actingAs($this->admin)->upload('Photo', filename: TestConstants::SAMPLE_FILE_GMP_IMAGE);
		$this->assertCreated($response);

		$response = $this->getJsonWithData('Album::photos', ['album_id' => 'unsorted']);
		$this->assertOk($response);
		$id = $response->json('photos.0.id');
		$response = $this->deleteJson('Photo', ['photo_ids' => [$id], 'from_id' => 'unsorted']);
		$this->assertNoContent($response);
	}

	public function testHeicPicture(): void
	{
		$this->catchFailureSilence = [];
		$response = $this->actingAs($this->admin)->upload('Photo', filename: TestConstants::SAMPLE_FILE_HEIC);
		$this->assertCreated($response);

		$response = $this->getJsonWithData('Album::photos', ['album_id' => 'unsorted']);
		$this->assertOk($response);
		$id = $response->json('photos.0.id');
		$response = $this->deleteJson('Photo', ['photo_ids' => [$id], 'from_id' => 'unsorted']);
		$this->assertNoContent($response);
	}

	public function testHeifPicture(): void
	{
		$this->catchFailureSilence = [];
		$response = $this->actingAs($this->admin)->upload('Photo', filename: TestConstants::SAMPLE_FILE_HEIF);
		$this->assertCreated($response);

		$response = $this->getJsonWithData('Album::photos', ['album_id' => 'unsorted']);
		$this->assertOk($response);
		$id = $response->json('photos.0.id');
		$response = $this->deleteJson('Photo', ['photo_ids' => [$id], 'from_id' => 'unsorted']);
		$this->assertNoContent($response);
	}

	public function testPhotoUploadDispatchesJobs(): void
	{
		// Fake only the recompute jobs, not the ProcessImageJob
		// This allows the photo upload to complete while capturing the recompute job dispatches
		Queue::fake([
			RecomputeAlbumStatsJob::class,
			RecomputeAlbumSizeJob::class,
		]);

		$this->catchFailureSilence = [];

		// Upload a photo to an album
		$response = $this->actingAs($this->admin)->upload('Photo', filename: TestConstants::SAMPLE_FILE_NIGHT_IMAGE, album_id: $this->album1->id);
		$this->assertCreated($response);

		// Assert that RecomputeAlbumStatsJob was dispatched for the album
		Queue::assertPushed(RecomputeAlbumStatsJob::class, function (RecomputeAlbumStatsJob $job): bool {
			return $job->album_id === $this->album1->id;
		});

		// Assert that RecomputeAlbumSizeJob was dispatched for the album
		Queue::assertPushed(RecomputeAlbumSizeJob::class, function (RecomputeAlbumSizeJob $job): bool {
			return $job->album_id === $this->album1->id;
		});

		$this->catchFailureSilence = ["App\Exceptions\MediaFileOperationException"];
	}

	/**
	 * Runs `$test` with userMayUpload1 at the given upload trust level.
	 */
	private function asTrustLevel(UserUploadTrustLevel $trust, \Closure $test): void
	{
		$this->userMayUpload1->upload_trust_level = $trust;
		$this->userMayUpload1->save();
		try {
			$test();
		} finally {
			$this->userMayUpload1->upload_trust_level = UserUploadTrustLevel::TRUSTED;
			$this->userMayUpload1->save();
		}
	}

	/**
	 * A still of userMayUpload1 in album1, approved after its upload.
	 */
	private function approvedStill(): string
	{
		$existing_ids = DB::table('photos')->pluck('id')->all();
		$this->assertCreated($this->actingAs($this->userMayUpload1)->upload('Photo', filename: TestConstants::SAMPLE_FILE_TRAIN_IMAGE, album_id: $this->album1->id));
		$still_id = DB::table('photos')->whereNotIn('id', $existing_ids)->sole()->id;
		DB::table('photos')->where('id', '=', $still_id)->update(['is_validated' => true]);

		return $still_id;
	}

	private function heldEvents(string $photo_id): int
	{
		return DB::table('photo_moderation_events')
			->where('photo_id', '=', $photo_id)
			->where('event', '=', ModerationEvent::HELD->value)
			->where('source', '=', ModerationSource::UPLOAD->value)
			->count();
	}
}
