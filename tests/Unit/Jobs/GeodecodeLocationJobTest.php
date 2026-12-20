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

namespace Tests\Unit\Jobs;

use App\Enum\JobStatus;
use App\Events\PhotoLocationDecoded;
use App\Jobs\GeodecodeLocationJob;
use App\Jobs\Middleware\WaitForRateLimit;
use App\Metadata\Extractor;
use App\Metadata\Geodecoder;
use App\Models\JobHistory;
use App\Models\Photo;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Sleep;
use Tests\AbstractTestCase;

/**
 * Unit tests for GeodecodeLocationJob.
 */
class GeodecodeLocationJobTest extends AbstractTestCase
{
	use DatabaseTransactions;

	protected function tearDown(): void
	{
		\Mockery::close();
		parent::tearDown();
	}

	public function testConstructorCreatesJobHistory(): void
	{
		$user = User::factory()->create();
		$photo = Photo::factory()->create([
			'owner_id' => $user->id,
			'title' => 'Test Photo',
			'latitude' => 48.8566,
			'longitude' => 2.3522,
		]);

		$job = new GeodecodeLocationJob($photo);

		$this->assertNotNull($job->photo_id);
		$this->assertEquals($photo->id, $job->photo_id);

		// Verify JobHistory was created
		$history = JobHistory::query()
			->where('owner_id', '=', $user->id)
			->where('status', '=', JobStatus::READY)
			->latest()
			->first();

		$this->assertNotNull($history);
		$this->assertStringContainsString('Geodecode location for Test Photo', $history->job);
		$this->assertStringContainsString($photo->id, $history->job);
	}

	public function testHandleSkipsWhenLatitudeIsNull(): void
	{
		$user = User::factory()->create();
		$photo = Photo::factory()->create([
			'owner_id' => $user->id,
			'latitude' => null,
			'longitude' => 2.3522,
			'location' => null,
		]);

		\Mockery::mock('alias:' . Geodecoder::class)
			->shouldNotReceive('getGeocoderProvider')
			->shouldNotReceive('decodeLocation_core');

		$job = new GeodecodeLocationJob($photo);
		$job->handle();

		// Verify photo was not updated
		$photo->refresh();
		$this->assertNull($photo->location);

		// Verify job history status is SUCCESS
		$history = JobHistory::query()
			->where('owner_id', '=', $user->id)
			->latest()
			->first();

		$this->assertNotNull($history);
		$this->assertEquals(JobStatus::SUCCESS, $history->status);
	}

	public function testHandleSkipsWhenLongitudeIsNull(): void
	{
		$user = User::factory()->create();
		$photo = Photo::factory()->create([
			'owner_id' => $user->id,
			'latitude' => 48.8566,
			'longitude' => null,
			'location' => null,
		]);

		\Mockery::mock('alias:' . Geodecoder::class)
			->shouldNotReceive('getGeocoderProvider')
			->shouldNotReceive('decodeLocation_core');

		$job = new GeodecodeLocationJob($photo);
		$job->handle();

		// Verify photo was not updated
		$photo->refresh();
		$this->assertNull($photo->location);

		// Verify job history status is SUCCESS
		$history = JobHistory::query()
			->where('owner_id', '=', $user->id)
			->latest()
			->first();

		$this->assertNotNull($history);
		$this->assertEquals(JobStatus::SUCCESS, $history->status);
	}

	public function testHandleDecodesLocationSuccessfully(): void
	{
		$user = User::factory()->create();
		$photo = Photo::factory()->create([
			'owner_id' => $user->id,
			'latitude' => 48.8566,
			'longitude' => 2.3522,
			'location' => null,
		]);

		\Mockery::mock('alias:' . Geodecoder::class)
			->shouldReceive('getGeocoderProvider')
			->once()
			->andReturn(\Mockery::mock())
			->shouldReceive('decodeLocation_core')
			->once()
			->with(48.8566, 2.3522, \Mockery::any())
			->andReturn('Paris, France');

		$job = new GeodecodeLocationJob($photo);
		$job->handle();

		// Verify photo was updated
		$photo->refresh();
		$this->assertEquals('Paris, France', $photo->location);

		// Verify job history status is SUCCESS
		$history = JobHistory::query()
			->where('owner_id', '=', $user->id)
			->latest()
			->first();

		$this->assertNotNull($history);
		$this->assertEquals(JobStatus::SUCCESS, $history->status);
	}

	public function testHandleDoesNotUpdatePhotoWithExistingLocation(): void
	{
		$user = User::factory()->create();
		$photo = Photo::factory()->create([
			'owner_id' => $user->id,
			'latitude' => 48.8566,
			'longitude' => 2.3522,
			'location' => 'Existing Location',
		]);

		\Mockery::mock('alias:' . Geodecoder::class)
			->shouldReceive('getGeocoderProvider')
			->once()
			->andReturn(\Mockery::mock())
			->shouldReceive('decodeLocation_core')
			->once()
			->with(48.8566, 2.3522, \Mockery::any())
			->andReturn('Paris, France');

		$job = new GeodecodeLocationJob($photo);
		$job->handle();

		// Verify photo was NOT updated (location remains the same)
		$photo->refresh();
		$this->assertEquals('Existing Location', $photo->location);
	}

	public function testHandleUpdatesPhotoWithEmptyLocation(): void
	{
		$user = User::factory()->create();
		$photo = Photo::factory()->create([
			'owner_id' => $user->id,
			'latitude' => 48.8566,
			'longitude' => 2.3522,
			'location' => '',
		]);

		\Mockery::mock('alias:' . Geodecoder::class)
			->shouldReceive('getGeocoderProvider')
			->once()
			->andReturn(\Mockery::mock())
			->shouldReceive('decodeLocation_core')
			->once()
			->with(48.8566, 2.3522, \Mockery::any())
			->andReturn('Paris, France');

		$job = new GeodecodeLocationJob($photo);
		$job->handle();

		// Verify photo was updated
		$photo->refresh();
		$this->assertEquals('Paris, France', $photo->location);
	}

	public function testHandleTruncatesLongLocation(): void
	{
		$user = User::factory()->create();
		$photo = Photo::factory()->create([
			'owner_id' => $user->id,
			'latitude' => 48.8566,
			'longitude' => 2.3522,
			'location' => null,
		]);

		// Create a location string longer than MAX_LOCATION_STRING_LENGTH
		$longLocation = str_repeat('A', Extractor::MAX_LOCATION_STRING_LENGTH + 50);
		$expectedLocation = str_repeat('A', Extractor::MAX_LOCATION_STRING_LENGTH);

		\Mockery::mock('alias:' . Geodecoder::class)
			->shouldReceive('getGeocoderProvider')
			->once()
			->andReturn(\Mockery::mock())
			->shouldReceive('decodeLocation_core')
			->once()
			->with(48.8566, 2.3522, \Mockery::any())
			->andReturn($longLocation);

		$job = new GeodecodeLocationJob($photo);
		$job->handle();

		// Verify photo location was truncated
		$photo->refresh();
		$this->assertEquals($expectedLocation, $photo->location);
		$this->assertEquals(Extractor::MAX_LOCATION_STRING_LENGTH, strlen($photo->location));
	}

	public function testHandleStoresNullWhenGeodecoderReturnsNull(): void
	{
		$user = User::factory()->create();
		$photo = Photo::factory()->create([
			'owner_id' => $user->id,
			'latitude' => 48.8566,
			'longitude' => 2.3522,
			'location' => null,
		]);

		\Mockery::mock('alias:' . Geodecoder::class)
			->shouldReceive('getGeocoderProvider')
			->once()
			->andReturn(\Mockery::mock())
			->shouldReceive('decodeLocation_core')
			->once()
			->with(48.8566, 2.3522, \Mockery::any())
			->andReturn(null);

		$job = new GeodecodeLocationJob($photo);
		$job->handle();

		// Verify photo location is null
		$photo->refresh();
		$this->assertNull($photo->location);

		// Verify job history status is SUCCESS
		$history = JobHistory::query()
			->where('owner_id', '=', $user->id)
			->latest()
			->first();

		$this->assertNotNull($history);
		$this->assertEquals(JobStatus::SUCCESS, $history->status);
	}

	/**
	 * Feature 131 (FR-131-05, S-131-09, Q-131-10): a written place name refreshes the caches holding it.
	 */
	public function testHandleDispatchesPhotoLocationDecodedWhenLocationWritten(): void
	{
		$photo = $this->decode(null, 'Paris, France');

		Event::assertDispatched(PhotoLocationDecoded::class, fn (PhotoLocationDecoded $event): bool => $event->photo_ids === [$photo->id]);
	}

	/**
	 * Feature 131 (S-131-09): nothing written, nothing to refresh.
	 */
	public function testHandleDoesNotDispatchPhotoLocationDecodedWhenLocationKept(): void
	{
		$this->decode('Existing Location', 'Paris, France');

		Event::assertNotDispatched(PhotoLocationDecoded::class);
	}

	/**
	 * Feature 131 (S-131-09).
	 */
	public function testHandleDoesNotDispatchPhotoLocationDecodedWhenNothingDecoded(): void
	{
		$this->decode(null, null);

		Event::assertNotDispatched(PhotoLocationDecoded::class);
	}

	/**
	 * PR #5116 review: the position is moved while the job waits on the
	 * geocoder. The name of the old position must not land on the new one,
	 * or the job queued for the new position could not write its own.
	 */
	public function testHandleDoesNotWriteLocationWhenPositionMovedDuringDecoding(): void
	{
		$photo = $this->decodeWhileMoving(['latitude' => 51.5072, 'longitude' => -0.1276]);

		self::assertNull($photo->fresh()->location);
		Event::assertNotDispatched(PhotoLocationDecoded::class);
	}

	/**
	 * PR #5116 review: the position is removed while the job waits on the geocoder.
	 */
	public function testHandleDoesNotWriteLocationWhenPositionRemovedDuringDecoding(): void
	{
		$photo = $this->decodeWhileMoving(['latitude' => null, 'longitude' => null]);

		self::assertNull($photo->fresh()->location);
		Event::assertNotDispatched(PhotoLocationDecoded::class);
	}

	/**
	 * Runs the job on a photo in Paris; the geocoder call moves the photo to
	 * `$position` (and clears its place name, as `SetPosition` does) before
	 * returning the name of Paris.
	 *
	 * @param array{latitude:?float,longitude:?float} $position
	 */
	private function decodeWhileMoving(array $position): Photo
	{
		$user = User::factory()->create();
		$photo = Photo::factory()->create([
			'owner_id' => $user->id,
			'latitude' => 48.8566,
			'longitude' => 2.3522,
			'location' => null,
		]);

		\Mockery::mock('alias:' . Geodecoder::class)
			->shouldReceive('getGeocoderProvider')
			->once()
			->andReturn(\Mockery::mock())
			->shouldReceive('decodeLocation_core')
			->once()
			->andReturnUsing(function () use ($photo, $position): string {
				Photo::query()->where('id', '=', $photo->id)->update([...$position, 'location' => null]);

				return 'Paris, France';
			});

		Event::fake([PhotoLocationDecoded::class]);
		$job = new GeodecodeLocationJob($photo);
		$job->handle();

		return $photo;
	}

	/**
	 * Runs the job on a photo in Paris with the given stored and decoded place names.
	 */
	private function decode(?string $stored, ?string $decoded): Photo
	{
		$user = User::factory()->create();
		$photo = Photo::factory()->create([
			'owner_id' => $user->id,
			'latitude' => 48.8566,
			'longitude' => 2.3522,
			'location' => $stored,
		]);

		\Mockery::mock('alias:' . Geodecoder::class)
			->shouldReceive('getGeocoderProvider')
			->once()
			->andReturn(\Mockery::mock())
			->shouldReceive('decodeLocation_core')
			->once()
			->andReturn($decoded);

		Event::fake([PhotoLocationDecoded::class]);
		$job = new GeodecodeLocationJob($photo);
		$job->handle();

		return $photo;
	}

	public function testMiddlewareWaitsForTheRateLimitWithPublicNominatim(): void
	{
		config(['features.v8' => true, 'services.local-geo-decoding.base_url' => '']);
		$user = User::factory()->create();
		$photo = Photo::factory()->create([
			'owner_id' => $user->id,
			'latitude' => 48.8566,
			'longitude' => 2.3522,
		]);

		$job = new GeodecodeLocationJob($photo);
		$middleware = $job->middleware();

		$this->assertCount(1, $middleware);
		$this->assertInstanceOf(WaitForRateLimit::class, $middleware[0]);
	}

	public function testMiddlewareIsEmptyWhenGeodecodingIsSelfHosted(): void
	{
		config(['features.v8' => true, 'services.local-geo-decoding.base_url' => 'http://geo.local']);
		$user = User::factory()->create();
		$photo = Photo::factory()->create([
			'owner_id' => $user->id,
			'latitude' => 48.8566,
			'longitude' => 2.3522,
		]);

		$job = new GeodecodeLocationJob($photo);

		$this->assertSame([], $job->middleware());
	}

	/**
	 * On the sync queue, a rate-limited job used to be released, which drops it:
	 * the photo never got a location and its history stayed READY.
	 */
	public function testSyncDispatchWithinTheSameSecondRunsEveryJob(): void
	{
		config(['features.v8' => true, 'services.local-geo-decoding.base_url' => '']);
		Carbon::setTestNow(Carbon::create(2026, 12, 3, 12, 0, 0));
		Sleep::fake(syncWithCarbon: true);
		$user = User::factory()->create();
		// No coordinates: handle() succeeds without calling Nominatim.
		$photos = Photo::factory()->count(2)->create([
			'owner_id' => $user->id,
			'latitude' => null,
			'longitude' => null,
		]);

		foreach ($photos as $photo) {
			GeodecodeLocationJob::dispatch($photo);
		}

		$statuses = JobHistory::query()
			->where('owner_id', '=', $user->id)
			->get()
			->map(fn (JobHistory $history) => $history->status)
			->all();
		$this->assertSame([JobStatus::SUCCESS, JobStatus::SUCCESS], $statuses);
		Sleep::assertSleptTimes(1);
	}
}
