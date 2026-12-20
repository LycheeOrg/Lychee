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

use App\Events\PhotoPositionChanged;
use App\Events\PhotoSaved;
use App\Jobs\GeodecodeLocationJob;
use App\Models\Album;
use App\Models\Configs;
use App\Models\Photo;
use App\Models\User;
use App\Repositories\ConfigManager;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature_v3\Base\BaseApiWithDataTest;

/**
 * Feature 131: the GPS position on `PATCH /Photo` (FR-131-03, ADR-131-01).
 */
class PhotoGpsEditTest extends BaseApiWithDataTest
{
	// The position of PhotoFactory::with_GPS_coordinates(), also its backup.
	private const FILE_LATITUDE = 51.81738;
	private const FILE_LONGITUDE = 5.86694306;
	private const FILE_ALTITUDE = 83.1;

	private const LOCATION = 'Nijmegen, Gelderland, Netherlands';

	private Album $album;
	private Photo $photo;
	private string $location_decoding;
	private string $gps_coordinate_display;

	public function setUp(): void
	{
		parent::setUp();
		// Configs::set() is not rolled back with the test transaction: restore them in tearDown().
		$this->location_decoding = resolve(ConfigManager::class)->getValueAsString('location_decoding');
		$this->gps_coordinate_display = resolve(ConfigManager::class)->getValueAsString('gps_coordinate_display');
		$this->album = Album::factory()->as_root()->owned_by($this->userMayUpload1)->create();
		$this->photo = Photo::factory()->owned_by($this->userMayUpload1)->with_GPS_coordinates()->in($this->album)->create(['location' => self::LOCATION]);
	}

	public function tearDown(): void
	{
		Configs::set('location_decoding', $this->location_decoding);
		Configs::set('gps_coordinate_display', $this->gps_coordinate_display);
		parent::tearDown();
	}

	/**
	 * S-131-01.
	 */
	public function testSetPosition(): void
	{
		$response = $this->edit($this->photo, ['is_gps_modified' => true, 'latitude' => 46.898392, 'longitude' => 102.768631, 'altitude' => 1633]);
		$this->assertOk($response);

		$photo = $this->photo->fresh();
		self::assertSame(46.898392, $photo->latitude);
		self::assertSame(102.768631, $photo->longitude);
		self::assertSame(1633.0, $photo->altitude);
		$this->assertFileBackupKept($photo);
		$response->assertJsonPath('precomputed.latitude', 46.898392);
		$response->assertJsonPath('precomputed.longitude', 102.768631);
	}

	/**
	 * S-131-01: a position without altitude on a photo that had none.
	 */
	public function testSetPositionOnPhotoWithoutOne(): void
	{
		$photo = Photo::factory()->owned_by($this->userMayUpload1)->in($this->album)->create();

		$this->assertOk($this->edit($photo, ['is_gps_modified' => true, 'latitude' => -33.856784, 'longitude' => 151.215297, 'altitude' => null]));

		$photo = $photo->fresh();
		self::assertSame(-33.856784, $photo->latitude);
		self::assertSame(151.215297, $photo->longitude);
		self::assertNull($photo->altitude);
		self::assertNull($photo->initial_latitude);
	}

	/**
	 * S-131-01: the limits of the ranges are accepted.
	 */
	public function testRangeLimitsAreAccepted(): void
	{
		$this->assertOk($this->edit($this->photo, ['is_gps_modified' => true, 'latitude' => 90, 'longitude' => -180, 'altitude' => -999999.9999]));

		$photo = $this->photo->fresh();
		self::assertSame(90.0, $photo->latitude);
		self::assertSame(-180.0, $photo->longitude);
		self::assertSame(-999999.9999, $photo->altitude);
	}

	/**
	 * S-131-01: values are rounded to the precision of their columns.
	 */
	public function testValuesAreRoundedToColumnPrecision(): void
	{
		$this->assertOk($this->edit($this->photo, ['is_gps_modified' => true, 'latitude' => 46.123456789, 'longitude' => 102.123456789, 'altitude' => 12.345678]));

		$photo = $this->photo->fresh();
		self::assertSame(46.12345679, $photo->latitude);
		self::assertSame(102.12345679, $photo->longitude);
		self::assertSame(12.3457, $photo->altitude);
	}

	/**
	 * S-131-02.
	 */
	public function testRemovePosition(): void
	{
		$this->assertOk($this->edit($this->photo, ['is_gps_modified' => true, 'latitude' => null, 'longitude' => null, 'altitude' => null]));

		$photo = $this->photo->fresh();
		self::assertNull($photo->latitude);
		self::assertNull($photo->longitude);
		self::assertNull($photo->altitude);
		$this->assertFileBackupKept($photo);
	}

	/**
	 * S-131-03.
	 */
	public function testResetToFilePosition(): void
	{
		$this->photo->forceFill(['latitude' => 10.5, 'longitude' => 20.5, 'altitude' => null])->save();

		$this->assertOk($this->edit($this->photo, ['is_gps_modified' => false]));

		$photo = $this->photo->fresh();
		self::assertSame(self::FILE_LATITUDE, $photo->latitude);
		self::assertSame(self::FILE_LONGITUDE, $photo->longitude);
		self::assertSame(self::FILE_ALTITUDE, $photo->altitude);
	}

	/**
	 * S-131-03: values sent with a reset are ignored.
	 */
	public function testResetIgnoresSentValues(): void
	{
		$this->photo->forceFill(['latitude' => 10.5, 'longitude' => 20.5])->save();

		$this->assertOk($this->edit($this->photo, ['is_gps_modified' => false, 'latitude' => 1.5, 'longitude' => 2.5]));

		self::assertSame(self::FILE_LATITUDE, $this->photo->fresh()->latitude);
	}

	/**
	 * S-131-04, NFR-131-01.
	 */
	public function testRequestWithoutFlagLeavesGpsUnchanged(): void
	{
		$this->photo->forceFill(['latitude' => 10.5, 'longitude' => 20.5, 'altitude' => null])->save();

		$this->assertOk($this->edit($this->photo, []));
		$this->assertOk($this->edit($this->photo, ['latitude' => 1.5, 'longitude' => 2.5, 'altitude' => 3.5]));

		$photo = $this->photo->fresh();
		self::assertSame(10.5, $photo->latitude);
		self::assertSame(20.5, $photo->longitude);
		self::assertNull($photo->altitude);
		$this->assertFileBackupKept($photo);
	}

	/**
	 * S-131-05.
	 *
	 * @param array<string,mixed> $gps
	 */
	#[DataProvider('invalidPositions')]
	public function testInvalidPositionIsRejected(array $gps): void
	{
		$this->assertUnprocessable($this->edit($this->photo, $gps));

		$photo = $this->photo->fresh();
		self::assertSame(self::FILE_LATITUDE, $photo->latitude);
		self::assertSame(self::FILE_LONGITUDE, $photo->longitude);
		self::assertSame(self::FILE_ALTITUDE, $photo->altitude);
	}

	/**
	 * @return array<string,array{0:array<string,mixed>}>
	 */
	public static function invalidPositions(): array
	{
		return [
			'latitude above 90' => [['is_gps_modified' => true, 'latitude' => 90.0001, 'longitude' => 0]],
			'latitude below -90' => [['is_gps_modified' => true, 'latitude' => -91, 'longitude' => 0]],
			'longitude above 180' => [['is_gps_modified' => true, 'latitude' => 0, 'longitude' => 180.5]],
			'longitude below -180' => [['is_gps_modified' => true, 'latitude' => 0, 'longitude' => -181]],
			'latitude without longitude' => [['is_gps_modified' => true, 'latitude' => 10]],
			'latitude with null longitude' => [['is_gps_modified' => true, 'latitude' => 10, 'longitude' => null]],
			'longitude without latitude' => [['is_gps_modified' => true, 'longitude' => 10]],
			'altitude without position' => [['is_gps_modified' => true, 'latitude' => null, 'longitude' => null, 'altitude' => 12]],
			'altitude out of range' => [['is_gps_modified' => true, 'latitude' => 0, 'longitude' => 0, 'altitude' => 1000000]],
			'non-numeric latitude' => [['is_gps_modified' => true, 'latitude' => 'north', 'longitude' => 0]],
			'non-numeric altitude' => [['is_gps_modified' => true, 'latitude' => 0, 'longitude' => 0, 'altitude' => 'high']],
			'non-boolean flag' => [['is_gps_modified' => 'yes', 'latitude' => 0, 'longitude' => 0]],
		];
	}

	/**
	 * S-131-06.
	 */
	public function testUserWithoutEditRightIsForbidden(): void
	{
		$this->assertForbidden($this->edit($this->photo, ['is_gps_modified' => true, 'latitude' => 0, 'longitude' => 0], $this->userMayUpload2));
		self::assertSame(self::FILE_LATITUDE, $this->photo->fresh()->latitude);
	}

	/**
	 * S-131-06.
	 */
	public function testGuestIsUnauthorized(): void
	{
		$this->assertUnauthorized($this->patchJson('Photo', $this->payload($this->photo, ['is_gps_modified' => true, 'latitude' => 0, 'longitude' => 0])));
		self::assertSame(self::FILE_LATITUDE, $this->photo->fresh()->latitude);
	}

	/**
	 * S-131-07: a new position clears the old place name and queues its decoding.
	 */
	public function testPositionChangeQueuesDecodingWhenEnabled(): void
	{
		Configs::set('location_decoding', '1');
		Queue::fake();

		$response = $this->edit($this->photo, ['is_gps_modified' => true, 'latitude' => 46.898392, 'longitude' => 102.768631]);
		$this->assertOk($response);

		self::assertNull($this->photo->fresh()->location);
		Queue::assertPushed(GeodecodeLocationJob::class, fn (GeodecodeLocationJob $job): bool => $job->photo_id === $this->photo->id);
	}

	/**
	 * S-131-07 (PR #5116 review): on the sync queue the decoding has already
	 * written the new place name when the response is built, through its own
	 * query. The response must carry it, not the stale `null` of the model.
	 * The job's handler is swapped so no request leaves the test; it writes
	 * the name as the job does.
	 */
	public function testResponseCarriesPlaceNameOfSynchronousDecoding(): void
	{
		Configs::set('location_decoding', '1');
		$this->app->instance('test.geodecode-handler', new class() {
			public function handle(GeodecodeLocationJob $job): void
			{
				Photo::query()->where('id', '=', $job->photo_id)->update(['location' => 'Ulaanbaatar, Mongolia']);
			}
		});
		Bus::map([GeodecodeLocationJob::class => 'test.geodecode-handler']);

		$response = $this->edit($this->photo, ['is_gps_modified' => true, 'latitude' => 46.898392, 'longitude' => 102.768631]);

		$this->assertOk($response);
		$response->assertJsonPath('preformatted.location', 'Ulaanbaatar, Mongolia');
	}

	/**
	 * S-131-07 (PR #5116 second review): a concurrent edit stores another
	 * position and its name between the save and the read-back. That name
	 * is not the one of the position in the response.
	 */
	public function testResponseHasNoPlaceNameWhenPositionMovedMeanwhile(): void
	{
		Configs::set('location_decoding', '1');
		$this->app->instance('test.geodecode-handler', new class() {
			public function handle(GeodecodeLocationJob $job): void
			{
				Photo::query()->where('id', '=', $job->photo_id)->update(['latitude' => 10.5, 'longitude' => 20.5, 'location' => 'Elsewhere']);
			}
		});
		Bus::map([GeodecodeLocationJob::class => 'test.geodecode-handler']);

		$response = $this->edit($this->photo, ['is_gps_modified' => true, 'latitude' => 46.898392, 'longitude' => 102.768631]);

		$this->assertOk($response);
		$response->assertJsonPath('preformatted.location', null);
	}

	/**
	 * S-131-07 (PR #5116 second review): the photo is loaded without a place
	 * name, and a decode of its old position stores one before the save. The
	 * save writes changed attributes only, so the name must be cleared
	 * explicitly, or it stays on the new position (and on a removed one).
	 */
	public function testNameOfOldPositionStoredBeforeTheSaveIsCleared(): void
	{
		Configs::set('location_decoding', '0');
		$this->photo->forceFill(['location' => null])->save();
		$id = $this->photo->id;
		Photo::saving(function (Photo $photo) use ($id): void {
			if ($photo->id === $id) {
				Photo::query()->where('id', '=', $id)->update(['location' => 'Old place']);
			}
		});

		$this->assertOk($this->edit($this->photo, ['is_gps_modified' => true, 'latitude' => 46.898392, 'longitude' => 102.768631]));

		self::assertNull($this->photo->fresh()->location);
	}

	/**
	 * S-131-07: a reset to the file position is a position change too.
	 */
	public function testResetQueuesDecodingWhenEnabled(): void
	{
		Configs::set('location_decoding', '1');
		$this->photo->forceFill(['latitude' => 10.5, 'longitude' => 20.5])->save();
		Queue::fake();

		$this->assertOk($this->edit($this->photo, ['is_gps_modified' => false]));

		self::assertNull($this->photo->fresh()->location);
		Queue::assertPushed(GeodecodeLocationJob::class);
	}

	/**
	 * S-131-07.
	 */
	public function testPositionChangeClearsLocationWithoutDecodingWhenDisabled(): void
	{
		Configs::set('location_decoding', '0');
		Queue::fake();

		$this->assertOk($this->edit($this->photo, ['is_gps_modified' => true, 'latitude' => 46.898392, 'longitude' => 102.768631]));

		self::assertNull($this->photo->fresh()->location);
		Queue::assertNotPushed(GeodecodeLocationJob::class);
	}

	/**
	 * S-131-07.
	 */
	public function testRemovalClearsLocationWithoutDecoding(): void
	{
		Configs::set('location_decoding', '1');
		Queue::fake();

		$this->assertOk($this->edit($this->photo, ['is_gps_modified' => true, 'latitude' => null, 'longitude' => null]));

		self::assertNull($this->photo->fresh()->location);
		Queue::assertNotPushed(GeodecodeLocationJob::class);
	}

	/**
	 * S-131-07.
	 */
	public function testAltitudeOnlyChangeKeepsLocation(): void
	{
		Configs::set('location_decoding', '1');
		Queue::fake();

		$this->assertOk($this->edit($this->photo, ['is_gps_modified' => true, 'latitude' => self::FILE_LATITUDE, 'longitude' => self::FILE_LONGITUDE, 'altitude' => 12]));

		self::assertSame(self::LOCATION, $this->photo->fresh()->location);
		Queue::assertNotPushed(GeodecodeLocationJob::class);
	}

	/**
	 * S-131-07, NFR-131-01.
	 */
	public function testRequestWithoutFlagKeepsLocation(): void
	{
		Configs::set('location_decoding', '1');
		Queue::fake();

		$this->assertOk($this->edit($this->photo, []));

		self::assertSame(self::LOCATION, $this->photo->fresh()->location);
		Queue::assertNotPushed(GeodecodeLocationJob::class);
	}

	/**
	 * S-131-08: a position change evicts the Map and details caches through PhotoSaved.
	 */
	#[DataProvider('positionChanges')]
	public function testPositionChangeDispatchesPhotoSaved(array $gps): void
	{
		// Matches the payload, and a first edit writes the title keys the
		// factory leaves out, so that afterwards nothing but the position changes.
		$this->photo->forceFill(['created_at' => '2021-01-01 00:00:00'])->save();
		$this->assertOk($this->edit($this->photo, []));
		Event::fake([PhotoSaved::class]);

		$this->assertOk($this->edit($this->photo, []));
		Event::assertNotDispatched(PhotoSaved::class);

		$this->assertOk($this->edit($this->photo, $gps));
		Event::assertDispatched(PhotoSaved::class, fn (PhotoSaved $event): bool => $event->photo_ids === [$this->photo->id]);
	}

	/**
	 * S-131-17 (Q-131-14 A): the caches `PhotoSaved` does not reach.
	 *
	 * @param array<string,mixed> $gps
	 */
	#[DataProvider('positionChanges')]
	public function testPositionChangeDispatchesPhotoPositionChanged(array $gps): void
	{
		$this->photo->forceFill(['created_at' => '2021-01-01 00:00:00'])->save();
		$this->assertOk($this->edit($this->photo, []));
		Event::fake([PhotoPositionChanged::class]);

		$this->assertOk($this->edit($this->photo, ['title' => 'Another title', 'is_gps_modified' => false]));
		Event::assertNotDispatched(PhotoPositionChanged::class);

		$this->assertOk($this->edit($this->photo, $gps));
		Event::assertDispatched(PhotoPositionChanged::class, fn (PhotoPositionChanged $event): bool => $event->photo_ids === [$this->photo->id]);
	}

	/**
	 * @return array<string,array{0:array<string,mixed>}>
	 */
	public static function positionChanges(): array
	{
		return [
			'moved' => [['is_gps_modified' => true, 'latitude' => 46.898392, 'longitude' => 102.768631]],
			'altitude only' => [['is_gps_modified' => true, 'latitude' => self::FILE_LATITUDE, 'longitude' => self::FILE_LONGITUDE, 'altitude' => 12]],
			'removed' => [['is_gps_modified' => true, 'latitude' => null, 'longitude' => null]],
		];
	}

	/**
	 * FR-131-07: the response tells whether the position differs from the file's.
	 */
	public function testResponseFlagsModifiedPosition(): void
	{
		$response = $this->edit($this->photo, []);
		$response->assertJsonPath('precomputed.is_gps_modified', false);

		$response = $this->edit($this->photo, ['is_gps_modified' => true, 'latitude' => 46.898392, 'longitude' => 102.768631]);
		$response->assertJsonPath('precomputed.is_gps_modified', true);

		$response = $this->edit($this->photo, ['is_gps_modified' => false]);
		$response->assertJsonPath('precomputed.is_gps_modified', false);
	}

	/**
	 * FR-131-07: a removed file position is a modification.
	 */
	public function testRemovedPositionIsFlaggedModified(): void
	{
		$response = $this->edit($this->photo, ['is_gps_modified' => true, 'latitude' => null, 'longitude' => null]);

		$response->assertJsonPath('precomputed.is_gps_modified', true);
		$response->assertJsonPath('precomputed.has_location', false);
	}

	/**
	 * FR-131-08, S-131-12: latitude and longitude are enough for a location.
	 */
	public function testHasLocationWithoutAltitude(): void
	{
		$response = $this->edit($this->photo, ['is_gps_modified' => true, 'latitude' => 46.898392, 'longitude' => 102.768631, 'altitude' => null]);

		$response->assertJsonPath('precomputed.has_location', true);
		$response->assertJsonPath('precomputed.altitude', null);
	}

	/**
	 * FR-131-07: the flag follows the coordinates' visibility.
	 */
	public function testModifiedFlagIsHiddenWithTheCoordinates(): void
	{
		$this->photo->forceFill(['latitude' => 10.5, 'longitude' => 20.5])->save();
		Configs::set('gps_coordinate_display', '0');

		$response = $this->edit($this->photo, []);

		$response->assertJsonPath('precomputed.latitude', null);
		$response->assertJsonPath('precomputed.is_gps_modified', false);
	}

	private function assertFileBackupKept(Photo $photo): void
	{
		self::assertSame(self::FILE_LATITUDE, $photo->initial_latitude);
		self::assertSame(self::FILE_LONGITUDE, $photo->initial_longitude);
		self::assertSame(self::FILE_ALTITUDE, $photo->initial_altitude);
	}

	/**
	 * @param array<string,mixed> $extra
	 */
	private function edit(Photo $photo, array $extra, ?User $user = null): TestResponse
	{
		return $this->actingAs($user ?? $this->userMayUpload1)->patchJson('Photo', $this->payload($photo, $extra));
	}

	/**
	 * @param array<string,mixed> $extra
	 *
	 * @return array<string,mixed>
	 */
	private function payload(Photo $photo, array $extra): array
	{
		return [
			'photo_id' => $photo->id,
			'title' => $photo->title,
			'description' => '',
			'tags' => [],
			'license' => 'none',
			'taken_at' => null,
			'upload_date' => '2021-01-01',
			'from_id' => $this->album->id,
			...$extra,
		];
	}
}
