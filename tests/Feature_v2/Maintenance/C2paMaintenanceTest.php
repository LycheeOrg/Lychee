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

namespace Tests\Feature_v2\Maintenance;

use App\Actions\Photo\C2pa\SaveC2paVerdict;
use App\DTO\ImageDimension;
use App\Enum\C2paCheckMode;
use App\Enum\C2paFailure;
use App\Enum\C2paState;
use App\Enum\SizeVariantType;
use App\Jobs\ValidateC2paJob;
use App\Metadata\C2pa\C2paVerdict;
use App\Models\Configs;
use App\Models\Photo;
use App\Models\PhotoC2pa;
use App\Models\SizeVariant;
use App\Repositories\ConfigManager;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\Feature_v2\Base\BaseApiWithDataTest;

/**
 * Feature 138, FR-138-16 (S-138-15): `Maintenance::c2pa` counts the photos
 * whose Content Credentials were never checked and checks a batch of them.
 */
class C2paMaintenanceTest extends BaseApiWithDataTest
{
	protected function setUp(): void
	{
		parent::setUp();
		$this->configure(['c2pa_enabled' => '1', 'has_c2patool' => '1']);
	}

	protected function tearDown(): void
	{
		Configs::set('maintenance_processing_limit', 1000);
		$this->configure(['c2pa_enabled' => '1', 'has_c2patool' => '2']);
		parent::tearDown();
	}

	public function testGuest(): void
	{
		$this->assertUnauthorized($this->getJsonWithData('Maintenance::c2pa'));
		$this->assertUnauthorized($this->postJson('Maintenance::c2pa'));
		$this->assertUnauthorized($this->postJson('Maintenance::c2paRetry'));
	}

	public function testUser(): void
	{
		$this->assertForbidden($this->actingAs($this->userLocked)->getJsonWithData('Maintenance::c2pa'));
		$this->assertForbidden($this->actingAs($this->userLocked)->postJson('Maintenance::c2pa'));
		$this->assertForbidden($this->actingAs($this->userLocked)->postJson('Maintenance::c2paRetry'));
	}

	public function testCountsThePhotosNotCheckedYet(): void
	{
		$total = Photo::query()->count();

		$response = $this->actingAs($this->admin)->getJsonWithData('Maintenance::c2pa');
		$this->assertOk($response);
		self::assertSame(['unchecked' => $total, 'failed' => 0, 'is_available' => true], $response->json());

		// Checked without a manifest: no longer counted. Could not be checked: counted apart.
		$this->store($this->photo1->id, new C2paVerdict(C2paState::NONE));
		$this->store($this->photo1b->id, C2paVerdict::failed(C2paFailure::MISSING_FILE));

		$response = $this->actingAs($this->admin)->getJsonWithData('Maintenance::c2pa');
		self::assertSame(['unchecked' => $total - 2, 'failed' => 1, 'is_available' => true], $response->json());
	}

	public function testPhotosInTheTrashAreLeftOut(): void
	{
		$total = Photo::query()->count();
		$this->store($this->photo1b->id, C2paVerdict::failed(C2paFailure::MISSING_FILE));
		$this->assertNoContent($this->actingAs($this->userMayUpload1)->deleteJson('Photo', ['photo_ids' => [$this->photo1->id, $this->photo1b->id], 'from_id' => $this->album1->id]));

		$response = $this->actingAs($this->admin)->getJsonWithData('Maintenance::c2pa');

		self::assertSame($total - 2, $response->json('unchecked'));
		self::assertSame(0, $response->json('failed'));
	}

	public function testSaysWhenNothingCanBeChecked(): void
	{
		$this->configure(['has_c2patool' => '0']);
		self::assertFalse($this->actingAs($this->admin)->getJsonWithData('Maintenance::c2pa')->json('is_available'));

		$this->configure(['has_c2patool' => '1', 'c2pa_enabled' => '0']);
		self::assertFalse($this->actingAs($this->admin)->getJsonWithData('Maintenance::c2pa')->json('is_available'));
	}

	public function testChecksABatchOfPhotos(): void
	{
		Queue::fake([ValidateC2paJob::class]);
		Configs::set('maintenance_processing_limit', 2);

		$response = $this->actingAs($this->admin)->postJson('Maintenance::c2pa');

		$this->assertNoContent($response);
		Queue::assertPushed(ValidateC2paJob::class, 2);
		Queue::assertPushed(ValidateC2paJob::class, fn (ValidateC2paJob $job): bool => $job->mode === C2paCheckMode::UNCHECKED);
	}

	public function testCheckedPhotosAreNotQueuedAgain(): void
	{
		Queue::fake([ValidateC2paJob::class]);
		foreach (Photo::query()->pluck('id') as $photo_id) {
			$this->store($photo_id, new C2paVerdict(C2paState::NONE));
		}

		$this->assertNoContent($this->actingAs($this->admin)->postJson('Maintenance::c2pa'));

		Queue::assertNothingPushed();
	}

	/**
	 * "Retry failed" queues the photos that could not be checked, those
	 * tried least recently first.
	 */
	public function testRetryQueuesTheFailedPhotosOldestTryFirst(): void
	{
		Queue::fake([ValidateC2paJob::class]);
		Configs::set('maintenance_processing_limit', 1);
		$this->store($this->photo1->id, C2paVerdict::failed(C2paFailure::TIMEOUT));
		$this->store($this->photo1b->id, C2paVerdict::failed(C2paFailure::UNREADABLE));
		$this->store($this->photo2->id, new C2paVerdict(C2paState::TRUSTED));
		DB::table('photo_c2pa')->where('size_variant_id', '=', self::originalIdOf($this->photo1->id))->update(['updated_at' => Carbon::now()->subDay()]);
		DB::table('photo_c2pa')->where('size_variant_id', '=', self::originalIdOf($this->photo1b->id))->update(['updated_at' => Carbon::now()->subDays(2)]);

		$response = $this->actingAs($this->admin)->postJson('Maintenance::c2paRetry');

		$this->assertNoContent($response);
		Queue::assertPushed(ValidateC2paJob::class, 1);
		Queue::assertPushed(ValidateC2paJob::class, fn (ValidateC2paJob $job): bool => $job->size_variant_id === self::originalIdOf($this->photo1b->id) && $job->mode === C2paCheckMode::FAILED);
	}

	/**
	 * D2, D16: a photo is counted once, and checked by its RAW when it has one.
	 */
	public function testAPhotoWithARawIsCheckedByItsRaw(): void
	{
		Queue::fake([ValidateC2paJob::class]);
		Configs::set('maintenance_processing_limit', 1000);
		$total = Photo::query()->count();
		$raw = $this->photo1->size_variants->create(SizeVariantType::RAW, 'raw/c2pa-test.dng', new ImageDimension(10, 10), 100);

		self::assertSame($total, $this->actingAs($this->admin)->getJsonWithData('Maintenance::c2pa')->json('unchecked'));
		$this->assertNoContent($this->actingAs($this->admin)->postJson('Maintenance::c2pa'));

		Queue::assertPushed(ValidateC2paJob::class, $total);
		Queue::assertPushed(ValidateC2paJob::class, fn (ValidateC2paJob $job): bool => $job->size_variant_id === $raw->id);
		Queue::assertNotPushed(ValidateC2paJob::class, fn (ValidateC2paJob $job): bool => $job->size_variant_id === self::originalIdOf($this->photo1->id));
	}

	/**
	 * S-138-25: an image uploaded as a new version while the RAW stayed
	 * current has a verdict on its ORIGINAL only: the photo is checked.
	 */
	public function testAVerdictOnEitherCurrentFileMakesThePhotoChecked(): void
	{
		$total = Photo::query()->count();
		$this->photo1->size_variants->create(SizeVariantType::RAW, 'raw/c2pa-test.dng', new ImageDimension(10, 10), 100);
		$this->store($this->photo1->id, new C2paVerdict(C2paState::TRUSTED));

		self::assertSame($total - 1, $this->actingAs($this->admin)->getJsonWithData('Maintenance::c2pa')->json('unchecked'));
	}

	public function testNothingIsQueuedWithoutTheValidator(): void
	{
		Queue::fake([ValidateC2paJob::class]);
		$this->configure(['has_c2patool' => '0']);

		$this->assertNoContent($this->actingAs($this->admin)->postJson('Maintenance::c2pa'));
		$this->assertNoContent($this->actingAs($this->admin)->postJson('Maintenance::c2paRetry'));

		Queue::assertNothingPushed();
		self::assertSame(0, PhotoC2pa::query()->count());
	}

	/**
	 * D16: the verdict of a photo without RAW sits on its ORIGINAL.
	 */
	private function store(string $photo_id, C2paVerdict $verdict): void
	{
		resolve(SaveC2paVerdict::class)->do(self::originalIdOf($photo_id), $verdict, is_upload_check: true, is_file_modified: false);
	}

	private static function originalIdOf(string $photo_id): int
	{
		return SizeVariant::query()->where('photo_id', '=', $photo_id)->where('type', '=', SizeVariantType::ORIGINAL->value)->firstOrFail()->id;
	}

	/**
	 * @param array<string,string> $values
	 */
	private function configure(array $values): void
	{
		foreach ($values as $key => $value) {
			Configs::set($key, $value);
		}
		resolve(ConfigManager::class)->invalidateCache();
	}
}
